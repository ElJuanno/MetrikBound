<?php

namespace App\Http\Controllers;

use App\Models\Answer;
use App\Models\Response;
use App\Models\Survey;
use App\Models\SurveyView;
use App\Support\AnswerFiles;
use App\Support\QuizGrader;
use App\Support\ResponseCsvExporter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ResultsController extends Controller
{
    /** Maximo de puntos que se dibujan en el histograma de una escala. */
    private const MAX_SCALE_POINTS = 100;

    /** Filas por pagina en la tabla de respondentes. */
    private const RESPONSES_PER_PAGE = 50;

    /** Respuestas por lote al recorrer answers. */
    private const ANSWER_CHUNK = 2000;

    /** Respuestas abiertas que se muestran; el resto se cuenta pero no se guarda. */
    private const OPEN_SAMPLE = 200;

    public function index()
    {
        $userId = auth()->id();

        // Propias y compartidas conmigo, en una sola lista
        $surveys = Survey::withCount('responses')
            ->where(function ($q) use ($userId) {
                $q->where('user_id', $userId)
                    ->orWhereHas('collaborators', fn ($c) => $c->where('user_id', $userId));
            })
            ->orderBy('created_at', 'desc')
            ->get();

        return view('results.index', compact('surveys'));
    }

    /**
     * Descarga de respuestas en CSV. Hasta ahora los datos no salian de la app.
     */
    public function export(Survey $survey)
    {
        abort_unless($survey->isReadableBy(auth()->user()), 403);

        return ResponseCsvExporter::stream($survey);
    }

    /**
     * Descarga de un adjunto.
     *
     * Los archivos viven en el disco privado: esta es la unica forma de
     * llegar a ellos, y comprueba que quien pide sea el dueno de la encuesta
     * a la que pertenece la respuesta.
     */
    public function downloadFile(Survey $survey, Answer $answer)
    {
        abort_unless($survey->isReadableBy(auth()->user()), 403);

        // La respuesta tiene que ser de ESTA encuesta: sin esto, un id ajeno
        // serviria para bajar el archivo de cualquier otra.
        abort_unless(
            $answer->response && (int) $answer->response->survey_id === (int) $survey->id,
            404
        );

        $archivo = AnswerFiles::decode($answer->value);

        abort_if($archivo === null, 404);

        return Storage::disk(AnswerFiles::disk())->download($archivo['path'], $archivo['name']);
    }

    public function show(Survey $survey)
    {
        // Leer resultados: el dueno y sus colaboradores. Editar sigue siendo
        // solo del dueno, y eso lo cuida BuilderController.
        abort_unless($survey->isReadableBy(auth()->user()), 403);

        // Antes se traian TODAS las respuestas con TODAS sus answers a memoria.
        // Con miles de respuestas eso se cae, y la vista solo necesita unos
        // pocos escalares mas una pagina de la tabla.
        $responseCount = Response::where('survey_id', $survey->id)->count();

        $latestResponse = Response::where('survey_id', $survey->id)
            ->orderByDesc('completed_at')
            ->first();

        $hasRegistered = Response::where('survey_id', $survey->id)
            ->where(function ($q) {
                $q->whereNotNull('user_id')->orWhere('meta_json', 'like', '%user_email%');
            })
            ->exists();

        $responses = Response::where('survey_id', $survey->id)
            ->with('user')
            ->orderByDesc('completed_at')
            ->paginate(self::RESPONSES_PER_PAGE)
            ->withQueryString();

        $builderState = is_array($survey->builder_state)
            ? $survey->builder_state
            : json_decode($survey->builder_state ?? '{}', true);

        $blocks = $builderState['blocks'] ?? [];

        // Examen: promedio y aprobados, en SQL para no traer las notas
        $quiz = null;

        // Mismo criterio que al corregir la entrega: un examen declarado y sin
        // preguntas puntuadas no tiene promedio ni aprobados que enseñar, y la
        // tarjeta saldria diciendo 0% sobre 0 puntos.
        $esExamen = QuizGrader::corrige($survey->settings_json, $blocks);

        if ($esExamen) {
            // La nota de corte la elige el autor: el 0.6 estaba escrito aqui y
            // la pantalla de quien responde usaba 50 por su cuenta, asi que un
            // 55 salia aprobado de un lado y suspenso del otro.
            $corte = QuizGrader::passMark($survey->settings_json);

            $fila = Response::where('survey_id', $survey->id)
                ->whereNotNull('score')
                ->selectRaw('AVG(score) as promedio, MAX(max_score) as maximo, COUNT(*) as total')
                ->selectRaw(
                    'SUM(CASE WHEN max_score > 0 AND score / max_score >= ? THEN 1 ELSE 0 END) as aprobados',
                    [$corte / 100]
                )
                ->first();

            $maximo = (float) ($fila->maximo ?? 0);
            $promedio = (float) ($fila->promedio ?? 0);

            $quiz = [
                'promedio' => round($promedio, 2),
                'maximo' => $maximo,
                'porcentaje' => QuizGrader::percentage($promedio, $maximo),
                'total' => (int) ($fila->total ?? 0),
                'aprobados' => (int) ($fila->aprobados ?? 0),
                'corte' => $corte,
            ];
        }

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

        // Agrupar por lotes, sin materializar todas las respuestas
        $answersByBlock = $this->groupAnswersByBlock($survey->id, $questionBlockIndexes, $indexByBlockId);

        $questions = collect($blocks)
            ->filter(fn ($block) => str_starts_with($block['kind'] ?? '', 'q_'))
            ->values();

        $stats = [];

        foreach ($questionBlockIndexes as $blockIndex) {
            $block = $blocks[$blockIndex];
            $kind = $block['kind'] ?? '';
            $props = $block['props'] ?? [];

            $resumen = $answersByBlock[$blockIndex] ?? ['n' => 0, 'counts' => [], 'sum' => 0, 'sample' => []];

            $stat = [
                'index' => $blockIndex,
                'kind' => $kind,
                'question' => $props['html'] ?? $props['label'] ?? 'Pregunta',
                'total_responses' => $resumen['n'],
                'data' => [],
            ];

            if (in_array($kind, ['q_radio', 'q_select', 'q_yesno'], true)) {
                $options = $kind === 'q_yesno' ? ['Sí', 'No'] : ($props['options'] ?? []);

                $stat['data'] = $this->buildDistribution($options, $resumen['counts'], $stat['total_responses']);
            } elseif ($kind === 'q_check') {
                $options = $props['options'] ?? [];
                $counts = [];

                // Se decodifica una vez por valor distinto y se multiplica
                foreach ($resumen['counts'] as $raw => $veces) {
                    foreach ($this->decodeMultiValue($raw) as $value) {
                        $counts[$value] = ($counts[$value] ?? 0) + $veces;
                    }
                }

                // Porcentaje sobre el total de respuestas, no de selecciones
                $stat['data'] = $this->buildDistribution($options, $counts, $stat['total_responses']);
            } elseif ($kind === 'q_matrix') {
                // valor = {indiceDeFila: columnaElegida}
                $cols = $props['options'] ?? [];
                $rows = $props['rows'] ?? [];
                $counts = [];

                foreach ($resumen['counts'] as $raw => $veces) {
                    $decoded = json_decode($raw, true);

                    if (! is_array($decoded)) {
                        continue;
                    }

                    foreach ($decoded as $rowIndex => $col) {
                        $label = ($rows[$rowIndex] ?? "Fila {$rowIndex}").': '.$col;
                        $counts[$label] = ($counts[$label] ?? 0) + $veces;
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

                foreach ($resumen['counts'] as $raw => $veces) {
                    $decoded = json_decode($raw, true);

                    if (! is_array($decoded)) {
                        continue;
                    }

                    foreach ($decoded as $optIndex => $position) {
                        $label = $options[$optIndex] ?? "Opción {$optIndex}";
                        $points[$label] = ($points[$label] ?? 0) + $veces * max(0, $total - (int) $position + 1);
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

                foreach ($resumen['counts'] as $raw => $veces) {
                    $counts[(int) $raw] = ($counts[(int) $raw] ?? 0) + $veces;
                }

                $sum = $resumen['sum'];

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
                // Preguntas abiertas: se muestran las primeras OPEN_SAMPLE.
                // El total sigue siendo el real, no el de la muestra.
                $stat['data'] = $resumen['sample'];
                $stat['truncated'] = $resumen['n'] > count($resumen['sample']);
            }

            // El texto libre no se puede comparar letra a letra: si la pregunta
            // puntua, el dueno tiene que poder ajustar cada respuesta a mano.
            // $props ya son las de este bloque.
            $stat['points'] = (float) ($props['points'] ?? 0);
            $stat['correccion_manual'] = $esExamen
                && $stat['points'] > 0
                && in_array($kind, ['q_text', 'q_textarea'], true);

            // Sin clave, la correccion del servidor no dio veredicto: esas
            // respuestas estan sin mirar, no falladas. Con clave si lo dio, y
            // lo que queda es ajustarlo, no revisarlo.
            $stat['sin_clave'] = ! isset($props['correct'])
                || $props['correct'] === ''
                || $props['correct'] === [];

            $stats[] = $stat;
        }

        $esDueno = $survey->isOwnedBy(auth()->user());
        $colaboradores = $esDueno ? $survey->viewers()->get() : collect();

        // Correccion a mano: cuanto queda por mirar. Sin este numero habia que
        // abrir pregunta por pregunta para descubrir si faltaba algo, y una
        // nota a medio corregir se ve igual que una terminada.
        $correccion = [
            'preguntas' => count(GradingController::preguntasCorregibles($blocks)),
            'sinRevisar' => 0,
        ];

        // Puntos sin revisar de cada entrega, solo de las que se estan
        // mostrando: esta pantalla no materializa todas las respuestas y esto
        // no puede ser la excepcion.
        $pendientesPorEntrega = [];

        if ($esDueno && $correccion['preguntas'] > 0) {
            $correccion['sinRevisar'] = GradingController::sinRevisar($survey->id, $blocks);

            $pendientesPorEntrega = GradingController::puntosSinRevisarPorEntrega(
                $survey->id,
                $blocks,
                $responses->pluck('id')->all()
            );
        }

        // Cuanta gente abrio el enlace frente a cuanta respondio. Es lo unico
        // que separa "nadie vio el enlace" de "lo vieron y se fueron": la
        // primera se arregla difundiendo y la segunda acortando la encuesta.
        $aperturas = SurveyView::where('survey_id', $survey->id)->count();

        $tasa = [
            'aperturas' => $aperturas,
            // Las aperturas se cuentan desde que existe la tabla: una encuesta
            // anterior tiene respuestas y ninguna apertura. Mostrar "0" al
            // lado de "12 respuestas" se lee como un numero roto, no como la
            // falta de dato que es.
            'sinDatos' => $aperturas === 0 && $responseCount > 0,
            // Se puede responder sin quedar registrado como apertura (enlaces
            // viejos, anteriores a esta cuenta), asi que el minimo es 0 y no
            // un negativo que no significa nada.
            'abandonos' => max(0, $aperturas - $responseCount),
            'porcentaje' => $aperturas > 0
                ? (int) round(min($responseCount, $aperturas) / $aperturas * 100)
                : null,
        ];

        return view('results.show', compact(
            'survey', 'responses', 'stats', 'questions',
            'responseCount', 'latestResponse', 'hasRegistered', 'quiz',
            'esDueno', 'colaboradores', 'tasa', 'correccion', 'pendientesPorEntrega'
        ));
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
    /**
     * Resume las respuestas por bloque SIN guardar una fila por answer.
     *
     * Por bloque devuelve:
     *   n       total de respuestas no vacias
     *   counts  valor => veces (acotado por valores distintos)
     *   sum     suma numerica, para promedios
     *   sample  primeras filas crudas, solo para preguntas abiertas
     *
     * Antes se acumulaba una fila por answer: con 18.000 answers eso son
     * 18.000 arrays vivos. Ahora la memoria depende de valores distintos, no
     * del volumen de respuestas.
     */
    private function groupAnswersByBlock(int $surveyId, array $questionBlockIndexes, array $indexByBlockId): array
    {
        $grouped = [];

        // El respaldo ordinal necesita saber cuantas answers vimos de cada
        // respuesta. Se lleva fuera del lote porque chunkById ordena por id y
        // las answers de una misma respuesta se insertan juntas.
        $ordinalPorRespuesta = [];

        // Se filtra por el join en vez de con whereIn(subconsulta): con
        // whereIn, cada lote volvia a resolver la subconsulta entera.
        // DB::table en vez de Eloquent: hidratar 18.000 modelos costaba mas
        // que la consulta misma. Aca solo se leen columnas.
        DB::table('answers')
            ->join('responses', 'responses.id', '=', 'answers.response_id')
            ->where('responses.survey_id', $surveyId)
            ->select('answers.id', 'answers.response_id', 'answers.block_id',
                'answers.block_index', 'answers.value', 'answers.awarded_points',
                'answers.graded_at', 'responses.completed_at')
            ->orderBy('answers.id')
            ->chunkById(self::ANSWER_CHUNK, function ($answers) use (&$grouped, &$ordinalPorRespuesta, $questionBlockIndexes, $indexByBlockId) {
                foreach ($answers as $answer) {
                    $ordinal = $ordinalPorRespuesta[$answer->response_id] ?? 0;
                    $ordinalPorRespuesta[$answer->response_id] = $ordinal + 1;

                    if ($answer->block_id !== null && isset($indexByBlockId[$answer->block_id])) {
                        $blockIndex = $indexByBlockId[$answer->block_id];
                    } elseif ($answer->block_index !== null) {
                        $blockIndex = $answer->block_index;
                    } else {
                        $blockIndex = $questionBlockIndexes[$ordinal] ?? null;
                    }

                    if ($blockIndex === null || $answer->value === null || $answer->value === '') {
                        continue;
                    }

                    if (! isset($grouped[$blockIndex])) {
                        $grouped[$blockIndex] = ['n' => 0, 'counts' => [], 'sum' => 0, 'sample' => []];
                    }

                    $g = &$grouped[$blockIndex];
                    $g['n']++;
                    $g['counts'][$answer->value] = ($g['counts'][$answer->value] ?? 0) + 1;
                    $g['sum'] += (int) $answer->value;

                    if (count($g['sample']) < self::OPEN_SAMPLE) {
                        $g['sample'][] = [
                            'value' => $answer->value,
                            'answer_id' => $answer->id,
                            'response_id' => $answer->response_id,
                            'awarded_points' => $answer->awarded_points,
                            // Sin esto, una respuesta corregida con 0 y otra que
                            // nadie ha mirado se dibujan igual.
                            'graded_at' => $answer->graded_at,
                            'date' => $answer->completed_at,
                        ];
                    }

                    unset($g);
                }
            }, 'answers.id', 'id');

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
