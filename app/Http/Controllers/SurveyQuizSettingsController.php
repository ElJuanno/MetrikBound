<?php

namespace App\Http\Controllers;

use App\Models\Survey;
use App\Support\QuizGrader;
use Illuminate\Http\Request;

/**
 * Los ajustes del examen: nota de corte, intentos y que ve quien responde.
 *
 * Son decisiones distintas y ninguna puede darse por supuesta: la nota se
 * suele querer mostrar, y las respuestas correctas casi nunca, porque quien
 * entrega una vez se lleva la clave y se la pasa al siguiente.
 *
 * Antes ninguna de las dos se podia elegir: QuizGrader las leia de
 * settings_json.quiz y no las escribia nadie, asi que el detalle corregido no
 * se mostraba jamas y el comentario que se escribe por pregunta no llegaba a
 * verse nunca.
 *
 * Ahora entran por dos sitios: el formulario de la pagina de resultados, que
 * recarga, y el panel del editor, que guarda por fetch. Por eso responde JSON
 * cuando se lo piden — el editor no puede recargarse sin perder la seleccion
 * y el zoom.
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
            'single_attempt' => ['nullable', 'boolean'],
        ]);

        $settings = $survey->settings_json ?? [];

        $settings['quiz'] = array_merge($settings['quiz'] ?? [], [
            'showScore' => (bool) ($datos['show_score'] ?? false),
            'showAnswers' => (bool) ($datos['show_answers'] ?? false),
            'passMark' => (int) ($datos['pass_mark'] ?? QuizGrader::APROBADO_POR_DEFECTO),
        ]);

        $cambios = ['settings_json' => $settings];

        // Solo si viene en la peticion. El formulario de resultados no manda
        // este campo, y tratarlo como "no marcado" le abriria los intentos
        // multiples a cada encuesta cuyo dueno tocara la nota de corte desde
        // alli — un ajuste que nadie pidio cambiar.
        if ($request->has('single_attempt')) {
            $cambios['allow_multiple_responses'] = ! (bool) ($datos['single_attempt'] ?? false);
        }

        $survey->update($cambios);

        $mensaje = 'Se guardaron los ajustes del examen.';

        if ($request->wantsJson()) {
            return response()->json([
                'ok' => true,
                'mensaje' => $mensaje,
                'quiz' => $settings['quiz'],
                'single_attempt' => ! $survey->allow_multiple_responses,
            ]);
        }

        return back()->with('success', $mensaje);
    }
}
