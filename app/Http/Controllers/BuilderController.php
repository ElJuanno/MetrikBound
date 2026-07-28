<?php

namespace App\Http\Controllers;

use App\Models\Survey;
use App\Support\SurveyTemplates;
use Illuminate\Http\Request;

class BuilderController extends Controller
{
    /**
     * El builder solo puede leer o modificar encuestas propias. Sin esto
     * cualquier usuario autenticado podia editar la encuesta de otro
     * simplemente cambiando el id de la URL.
     */
    private function authorizeSurvey(Survey $survey): void
    {
        abort_unless((int) $survey->user_id === (int) auth()->id(), 403);
    }

    public function edit(Survey $survey)
    {
        $this->authorizeSurvey($survey);

        // Generar token si no existe
        if (empty($survey->share_token)) {
            $survey->share_token = \Illuminate\Support\Str::uuid()->toString();
            $survey->save();
        }

        // Priorizar builder_state si existe y tiene bloques
        $savedState = is_array($survey->builder_state)
            ? $survey->builder_state
            : json_decode($survey->builder_state ?? '{}', true);

        if (! empty($savedState['blocks'])) {
            // Usar el estado guardado directamente
            $builderState = [
                'v' => $savedState['v'] ?? 2,
                'page' => $savedState['page'] ?? null,
                'blocks' => $savedState['blocks'],
            ];

            return view('builder.edit', compact('survey', 'builderState'));
        }

        // Si no hay builder_state, cargar desde bloques individuales
        $survey->load([
            'blocks.question.options',
        ]);

        $blocks = $survey->blocks
            ->sortBy('position')
            ->map(function ($block) {
                $props = $block->props_json ?? [];

                $kind = $this->mapDbTypeToBuilderKind(
                    $block->type,
                    $block->question?->type
                );

                // Priorizar el texto guardado en props_json
                $html = $props['text']
                    ?? $props['label']
                    ?? $props['html']
                    ?? $block->question?->title
                    ?? $this->getDefaultText($kind);

                $options = $props['options']
                    ?? ($block->question
                        ? $block->question->options->pluck('label')->values()->all()
                        : null);

                return [
                    'id' => 'db_'.$block->id,
                    'dbId' => $block->id,
                    'questionId' => $block->question_id,
                    'optionIds' => $block->question
                        ? $block->question->options->pluck('id')->values()->all()
                        : [],
                    'kind' => $kind,
                    'variant' => null,
                    'x' => (int) ($block->x ?? 80),
                    'y' => (int) ($block->y ?? 120),
                    'w' => (int) ($block->width ?? 360),
                    'h' => $block->height ? (int) $block->height : null,
                    'locked' => false,
                    'z' => (int) ($block->position ?? 1),
                    'props' => [
                        'html' => $html,
                        'align' => $props['textAlign'] ?? $props['align'] ?? 'left',
                        'required' => (bool) ($props['required'] ?? $block->question?->is_required ?? false),
                        'options' => $options,
                        'font' => $props['font'] ?? 'system',
                        'fontSize' => (int) ($props['fontSize'] ?? 14),
                        'color' => $props['color'] ?? '',
                        'bg' => $props['backgroundColor'] ?? $props['bg'] ?? '',
                        'alpha' => (int) ($props['alpha'] ?? 100),
                        'optColor' => $props['optionColor'] ?? $props['optColor'] ?? '',
                        'img' => $props['src'] ?? $props['img'] ?? null,
                        'min' => (int) ($props['min'] ?? 1),
                        'max' => (int) ($props['max'] ?? ($kind === 'q_numeric' ? 10 : 5)),
                        'stars' => (int) ($props['stars'] ?? 5),
                    ],
                ];
            })
            ->values()
            ->all();

        $builderState = [
            'v' => 2,
            'page' => null,
            'blocks' => $blocks,
        ];

        return view('builder.edit', compact('survey', 'builderState'));
    }

    private function getDefaultText($kind): string
    {
        return match ($kind) {
            'title' => 'Título',
            'text' => 'Texto',
            'q_text' => 'Pregunta',
            'q_radio' => 'Pregunta de opción múltiple',
            'q_check' => 'Pregunta de checkbox',
            'q_select' => 'Pregunta de selección',
            'q_scale' => 'Escala 1-5',
            'q_date' => 'Fecha',
            'q_yesno' => '¿Estás de acuerdo?',
            'q_stars' => 'Califica tu experiencia',
            'q_numeric' => 'Del 1 al 10',
            default => 'Bloque',
        };
    }

    private function mapDbTypeToBuilderKind(?string $blockType, ?string $questionType = null): string
    {
        return match ($questionType ?: $blockType) {
            'title' => 'title',
            'paragraph' => 'text',
            'divider' => 'divider',
            'image' => 'img',
            'text' => 'q_text',
            'radio' => 'q_radio',
            'checkbox' => 'q_check',
            'select' => 'q_select',
            'scale' => 'q_scale',
            'date' => 'q_date',
            'textarea' => 'q_textarea',
            'email' => 'q_email',
            'phone' => 'q_phone',
            'number' => 'q_numeric',
            'rating' => 'q_stars',
            default => 'text',
        };
    }

    /**
     * Catalogo de plantillas para el panel del builder. Se sirve aparte y no
     * embebido en la vista: son ~10 plantillas con todos sus bloques y solo
     * hacen falta si el usuario abre la pestana.
     */
    public function templates()
    {
        return response()->json([
            'templates' => SurveyTemplates::forBuilder(),
        ]);
    }

    public function autosave(Request $request, Survey $survey)
    {
        $this->authorizeSurvey($survey);

        // 'required': una peticion malformada no debe vaciar la encuesta
        $data = $request->validate([
            'builder_state' => ['required', 'array'],
            'builder_state.blocks' => ['present', 'array'],
        ]);

        $survey->builder_state = $data['builder_state'];
        $survey->last_saved_at = now();
        $survey->save();

        return response()->json([
            'ok' => true,
            'message' => 'Guardado automático correcto.',
            'saved_at' => $survey->last_saved_at->format('H:i'),
        ]);
    }
}
