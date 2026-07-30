<?php

namespace App\Http\Controllers;

use App\Models\Answer;
use App\Models\Survey;
use Illuminate\Http\Request;

/**
 * Correccion a mano de una respuesta suelta.
 *
 * La correccion automatica compara el texto tal cual, sin distinguir
 * mayusculas ni espacios de sobra. Eso alcanza para una opcion elegida de una
 * lista, pero no para texto libre: nadie escribe "Nilo", "el Nilo" y "rio
 * Nilo" igual, y las tres son correctas. Aqui el dueno ajusta los puntos y la
 * nota de esa persona se recalcula.
 */
class GradingController extends Controller
{
    public function update(Request $request, Survey $survey, Answer $answer)
    {
        abort_unless($survey->isOwnedBy($request->user()), 403);

        // La respuesta tiene que ser de esta encuesta: sin esto, sabiendo un
        // id se podrian tocar las notas de otra.
        abort_unless($answer->response->survey_id === $survey->id, 404);

        $maximo = $this->puntosDeLaPregunta($survey, $answer);

        $datos = $request->validate([
            'awarded_points' => ['required', 'numeric', 'min:0', 'max:'.$maximo],
        ], [
            'awarded_points.max' => "Esa pregunta vale $maximo puntos como máximo.",
        ]);

        $answer->update(['awarded_points' => $datos['awarded_points']]);

        $this->recalcularNota($answer);

        return back()->with('success', 'Nota actualizada.');
    }

    /** Cuanto vale la pregunta a la que contesta esta respuesta. */
    private function puntosDeLaPregunta(Survey $survey, Answer $answer): float
    {
        $bloques = $survey->builder_state['blocks'] ?? [];

        foreach ($bloques as $indice => $bloque) {
            $mismoBloque = ($bloque['id'] ?? null) === $answer->block_id
                || $indice === $answer->block_index;

            if ($mismoBloque) {
                return (float) ($bloque['props']['points'] ?? 0);
            }
        }

        return 0.0;
    }

    /**
     * La nota es la suma de lo concedido a cada respuesta.
     *
     * No se vuelve a comparar contra la clave: si esta cambio despues, la
     * persona veria una nota distinta de la que se le mostro al enviar.
     */
    private function recalcularNota(Answer $answer): void
    {
        $response = $answer->response;

        $response->update([
            'score' => (float) $response->answers()->sum('awarded_points'),
        ]);
    }
}
