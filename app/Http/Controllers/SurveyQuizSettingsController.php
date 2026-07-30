<?php

namespace App\Http\Controllers;

use App\Models\Survey;
use App\Support\QuizGrader;
use Illuminate\Http\Request;

/**
 * Que ve quien responde despues de entregar un examen.
 *
 * Son dos decisiones distintas y ninguna puede darse por supuesta: la nota se
 * suele querer mostrar, y las respuestas correctas casi nunca, porque quien
 * entrega una vez se lleva la clave y se la pasa al siguiente.
 *
 * Antes ninguna de las dos se podia elegir: QuizGrader las leia de
 * settings_json.quiz y no las escribia nadie, asi que el detalle corregido no
 * se mostraba jamas y el comentario que se escribe por pregunta no llegaba a
 * verse nunca.
 */
class SurveyQuizSettingsController extends Controller
{
    public function update(Request $request, Survey $survey)
    {
        abort_unless($survey->isOwnedBy($request->user()), 403);

        $datos = $request->validate([
            'show_score' => ['nullable', 'boolean'],
            'show_answers' => ['nullable', 'boolean'],
            // Con 0 aprueba una hoja en blanco y con mas de 100 no aprueba
            // nadie: las dos dejan el examen sin sentido.
            'pass_mark' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $settings = $survey->settings_json ?? [];

        $settings['quiz'] = array_merge($settings['quiz'] ?? [], [
            'showScore' => (bool) ($datos['show_score'] ?? false),
            'showAnswers' => (bool) ($datos['show_answers'] ?? false),
            'passMark' => (int) ($datos['pass_mark'] ?? QuizGrader::APROBADO_POR_DEFECTO),
        ]);

        $survey->update(['settings_json' => $settings]);

        return back()->with('success', 'Se actualizó qué ve quien responde.');
    }
}
