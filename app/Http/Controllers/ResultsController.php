<?php

namespace App\Http\Controllers;

use App\Models\Response;
use App\Models\Survey;

class ResultsController extends Controller
{
    /** Maximo de puntos que se dibujan en el histograma de una escala. */
    private const MAX_SCALE_POINTS = 100;

    public function index()
    {
        $surveys = Survey::where('user_id', auth()->id())
            ->withCount('responses')
            ->orderBy('created_at', 'desc')
            ->get();

        return view('results.index', compact('surveys'));
    }

    public function show(Survey $survey)
    {
        // Verificar que el usuario sea dueno de la encuesta
        abort_unless($survey->user_id === auth()->id(), 403);

        $responses = Response::where('survey_id', $survey->id)
            ->with(['answers', 'user'])
            ->orderBy('completed_at', 'desc')
            ->get();

        $builderState = is_array($survey->builder_state)
            ? $survey->builder_state
            : json_decode($survey->builder_state ?? '{}', true);

        $blocks = $builderState['blocks'] ?? [];

        // Indices de los bloques que son preguntas, en orden, y su id estable
        $questionBlockIndexes = [];
        $indexByBlockId = [];

        foreach ($blocks as $blockIndex => $block) {
            if (! str_starts_with($block['kind'] ?? '', 'q_')) {
                continue;
            }

            $questionBlockIndexes[] = $blockIndex;

            if (! empty($block['id'])) {
                $indexByBlockId[$block['id']] = $blockIndex;
            }
        }

        // Agrupar las respuestas por indice de bloque una sola vez
        $answersByBlock = $this->groupAnswersByBlock($responses, $questionBlockIndexes, $indexByBlockId);

        $questions = collect($blocks)
            ->filter(fn ($block) => str_starts_with($block['kind'] ?? '', 'q_'))
            ->values();

        $stats = [];

        foreach ($questionBlockIndexes as $blockIndex) {
            $block = $blocks[$blockIndex];
            $kind = $block['kind'] ?? '';
            $props = $block['props'] ?? [];

            $questionAnswers = $answersByBlock[$blockIndex] ?? [];

            $stat = [
                'index' => $blockIndex,
                'kind' => $kind,
                'question' => $props['html'] ?? $props['label'] ?? 'Pregunta',
                'total_responses' => count($questionAnswers),
                'data' => [],
            ];

            if (in_array($kind, ['q_radio', 'q_select', 'q_yesno'], true)) {
                $options = $kind === 'q_yesno' ? ['Sí', 'No'] : ($props['options'] ?? []);
                $counts = [];

                foreach ($questionAnswers as $answer) {
                    $counts[$answer['value']] = ($counts[$answer['value']] ?? 0) + 1;
                }

                $stat['data'] = $this->buildDistribution($options, $counts, $stat['total_responses']);
            } elseif ($kind === 'q_check') {
                $options = $props['options'] ?? [];
                $counts = [];

                foreach ($questionAnswers as $answer) {
                    foreach ($this->decodeMultiValue($answer['value']) as $value) {
                        $counts[$value] = ($counts[$value] ?? 0) + 1;
                    }
                }

                // Porcentaje sobre el total de respuestas, no de selecciones
                $stat['data'] = $this->buildDistribution($options, $counts, $stat['total_responses']);
            } elseif ($kind === 'q_matrix') {
                // valor = {indiceDeFila: columnaElegida}
                $cols = $props['options'] ?? [];
                $rows = $props['rows'] ?? [];
                $counts = [];

                foreach ($questionAnswers as $answer) {
                    $decoded = json_decode($answer['value'], true);

                    if (! is_array($decoded)) {
                        continue;
                    }

                    foreach ($decoded as $rowIndex => $col) {
                        $label = ($rows[$rowIndex] ?? "Fila {$rowIndex}").': '.$col;
                        $counts[$label] = ($counts[$label] ?? 0) + 1;
                    }
                }

                $labels = [];
                foreach ($rows as $row) {
                    foreach ($cols as $col) {
                        $labels[] = $row.': '.$col;
                    }
                }

                $stat['data'] = $this->buildDistribution($labels, $counts, $stat['total_responses']);
            } elseif ($kind === 'q_ranking') {
                // valor = {indiceDeOpcion: posicion}. Se agrega por conteo de
                // Borda: la primera posicion suma n puntos, la ultima 1.
                $options = $props['options'] ?? [];
                $total = count($options);
                $points = [];

                foreach ($questionAnswers as $answer) {
                    $decoded = json_decode($answer['value'], true);

                    if (! is_array($decoded)) {
                        continue;
                    }

                    foreach ($decoded as $optIndex => $position) {
                        $label = $options[$optIndex] ?? "Opción {$optIndex}";
                        $points[$label] = ($points[$label] ?? 0) + max(0, $total - (int) $position + 1);
                    }
                }

                $maxPoints = $points ? max($points) : 0;

                $stat['data'] = array_map(fn ($label) => [
                    'label' => $label,
                    'count' => $points[$label] ?? 0,
                    'percentage' => $maxPoints > 0 ? round((($points[$label] ?? 0) / $maxPoints) * 100, 1) : 0,
                ], $options);
            } elseif (in_array($kind, ['q_scale', 'q_numeric', 'q_stars', 'q_nps'], true)) {
                [$min, $max] = $this->scaleRange($kind, $props);

                $counts = [];
                $sum = 0;

                foreach ($questionAnswers as $answer) {
                    $value = (int) $answer['value'];
                    $counts[$value] = ($counts[$value] ?? 0) + 1;
                    $sum += $value;
                }

                // Tope defensivo: props corruptas no deben generar un histograma gigante
                $scale = range($min, min(max($min, $max), $min + self::MAX_SCALE_POINTS));

                $stat['data'] = $this->buildDistribution(
                    array_map('strval', $scale),
                    $this->stringKeys($counts),
                    $stat['total_responses']
                );

                $stat['average'] = $stat['total_responses'] > 0
                    ? round($sum / $stat['total_responses'], 2)
                    : 0;
            } else {
                // Preguntas abiertas (texto, fecha)
                $stat['data'] = $questionAnswers;
            }

            $stats[] = $stat;
        }

        return view('results.show', compact('survey', 'responses', 'stats', 'questions'));
    }

    /**
     * Relaciona cada respuesta con su bloque de pregunta.
     *
     * Tres niveles, del mas confiable al menos:
     *   1. block_id  - id estable del bloque; sobrevive a reordenar y borrar.
     *   2. block_index - posicional: se rompe si se reordenan preguntas.
     *   3. ordinal   - respuestas viejas sin ninguna de las dos columnas; solo
     *      aproximado, porque una pregunta salteada no genera fila.
     */
    private function groupAnswersByBlock($responses, array $questionBlockIndexes, array $indexByBlockId): array
    {
        $grouped = [];

        foreach ($responses as $response) {
            $ordinal = 0;

            foreach ($response->answers as $answer) {
                $blockIndex = null;

                if ($answer->block_id !== null && isset($indexByBlockId[$answer->block_id])) {
                    $blockIndex = $indexByBlockId[$answer->block_id];
                } elseif ($answer->block_index !== null) {
                    $blockIndex = $answer->block_index;
                } else {
                    $blockIndex = $questionBlockIndexes[$ordinal] ?? null;
                }

                $ordinal++;

                if ($blockIndex === null || $answer->value === null || $answer->value === '') {
                    continue;
                }

                $grouped[$blockIndex][] = [
                    'value' => $answer->value,
                    'response_id' => $response->id,
                    'date' => $response->completed_at,
                ];
            }
        }

        return $grouped;
    }

    /**
     * @return array<int, array{label: string, count: int, percentage: float}>
     */
    private function buildDistribution(array $labels, array $counts, int $total): array
    {
        $data = [];

        foreach ($labels as $label) {
            $count = $counts[$label] ?? 0;

            $data[] = [
                'label' => $label,
                'count' => $count,
                'percentage' => $total > 0 ? round(($count / $total) * 100, 1) : 0,
            ];
        }

        return $data;
    }

    private function decodeMultiValue($value): array
    {
        if (is_string($value) && (str_starts_with($value, '[') || str_starts_with($value, '{'))) {
            $decoded = json_decode($value, true);

            return is_array($decoded) ? $decoded : [];
        }

        return [$value];
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function scaleRange(string $kind, array $props): array
    {
        return match ($kind) {
            'q_stars' => [1, (int) ($props['stars'] ?? 5)],
            'q_numeric' => [(int) ($props['min'] ?? 1), (int) ($props['max'] ?? 10)],
            'q_nps' => [0, 10],
            default => [(int) ($props['min'] ?? 1), (int) ($props['max'] ?? 5)],
        };
    }

    private function stringKeys(array $counts): array
    {
        $out = [];

        foreach ($counts as $key => $value) {
            $out[(string) $key] = $value;
        }

        return $out;
    }
}
