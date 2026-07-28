<?php

namespace App\Support;

use App\Models\Question;
use App\Models\QuestionOption;
use App\Models\Survey;
use App\Models\SurveyBlock;
use Illuminate\Support\Facades\DB;

/**
 * Proyeccion normalizada de builder_state.
 *
 * survey_blocks + questions + question_options son una copia derivada, no la
 * fuente de verdad. Antes se escribian en CADA edicion del builder, con un
 * POST/PUT por bloque ademas del autosave: el doble del camino de escritura
 * para algo que casi nunca se lee.
 *
 * Ahora se regeneran de una sola vez al publicar, que es cuando tiene sentido
 * tener el contenido de la encuesta en tablas consultables.
 */
class SurveyProjection
{
    /**
     * Reconstruye la proyeccion de una encuesta desde su builder_state.
     *
     * @return int cantidad de bloques proyectados
     */
    public static function rebuild(Survey $survey): int
    {
        $state = is_array($survey->builder_state)
            ? $survey->builder_state
            : json_decode($survey->builder_state ?? '{}', true);

        $blocks = $state['blocks'] ?? [];

        return DB::transaction(function () use ($survey, $blocks) {
            // Se rehace entera: intentar diferenciar cuesta mas que rehacerla
            Question::where('survey_id', $survey->id)->delete();
            SurveyBlock::where('survey_id', $survey->id)->delete();

            $position = 0;

            foreach ($blocks as $block) {
                $position++;

                $kind = $block['kind'] ?? 'text';
                $props = $block['props'] ?? [];
                $mapped = self::mapKind($kind);

                $question = null;

                if ($mapped['block_kind'] === 'question') {
                    $question = Question::create([
                        'survey_id' => $survey->id,
                        'section_id' => null,
                        'block_kind' => 'question',
                        'type' => $mapped['question_type'],
                        'title' => $props['html'] ?? $props['label'] ?? 'Pregunta',
                        'description' => null,
                        'is_required' => (bool) ($props['required'] ?? false),
                        'position' => $position,
                        'config_json' => self::questionConfig($kind, $props),
                        'validation_json' => [],
                    ]);

                    foreach (self::optionLabels($props) as $index => $label) {
                        QuestionOption::create([
                            'question_id' => $question->id,
                            'label' => $label,
                            'value' => $label,
                            'position' => $index + 1,
                        ]);
                    }
                }

                SurveyBlock::create([
                    'survey_id' => $survey->id,
                    'question_id' => $question?->id,
                    'type' => $mapped['block_type'],
                    'position' => $position,
                    'x' => (int) ($block['x'] ?? 0),
                    'y' => (int) ($block['y'] ?? 0),
                    'width' => (int) ($block['w'] ?? 360),
                    'height' => isset($block['h']) ? (int) $block['h'] : null,
                    'props_json' => $props,
                ]);
            }

            return count($blocks);
        });
    }

    /**
     * kind del builder -> tipos de las tablas normalizadas.
     *
     * @return array{block_kind: string, block_type: string, question_type: ?string}
     */
    public static function mapKind(string $kind): array
    {
        $question = fn (string $type) => [
            'block_kind' => 'question',
            'block_type' => $type,
            'question_type' => $type,
        ];

        $content = fn (string $type) => [
            'block_kind' => 'content',
            'block_type' => $type,
            'question_type' => null,
        ];

        return match ($kind) {
            'title' => $content('title'),
            'divider' => $content('divider'),
            'img' => $content('image'),

            'q_text' => $question('text'),
            'q_textarea' => $question('textarea'),
            'q_email' => $question('email'),
            'q_phone' => $question('phone'),
            'q_radio', 'q_yesno' => $question('radio'),
            'q_check', 'q_matrix', 'q_ranking' => $question('checkbox'),
            'q_select' => $question('select'),
            'q_scale', 'q_nps' => $question('scale'),
            'q_numeric' => $question('number'),
            'q_stars' => $question('rating'),
            'q_date' => $question('date'),

            // Todo lo decorativo cae aca: bandas, formas, listas, tablas...
            default => $content('paragraph'),
        };
    }

    /**
     * @return array<int, string>
     */
    private static function optionLabels(array $props): array
    {
        $options = $props['options'] ?? [];

        if (! is_array($options)) {
            return [];
        }

        $labels = [];

        foreach ($options as $option) {
            $label = trim((string) (is_array($option) ? ($option[0] ?? '') : $option));

            if ($label !== '') {
                $labels[] = $label;
            }
        }

        return $labels;
    }

    private static function questionConfig(string $kind, array $props): array
    {
        return match ($kind) {
            'q_text', 'q_textarea', 'q_email', 'q_phone' => [
                'placeholder' => $props['placeholder'] ?? null,
            ],
            'q_scale', 'q_numeric' => [
                'min' => (int) ($props['min'] ?? 1),
                'max' => (int) ($props['max'] ?? 5),
                'step' => 1,
            ],
            'q_nps' => ['min' => 0, 'max' => 10, 'step' => 1],
            'q_stars' => ['stars' => (int) ($props['stars'] ?? 5)],
            'q_matrix' => ['rows' => $props['rows'] ?? []],
            'q_date' => ['format' => 'Y-m-d'],
            default => [],
        };
    }
}
