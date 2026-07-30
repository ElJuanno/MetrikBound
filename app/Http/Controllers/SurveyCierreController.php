<?php

namespace App\Http\Controllers;

use App\Models\Survey;
use App\Support\SafeHtml;
use Illuminate\Http\Request;

/**
 * El mensaje que lee quien acaba de responder.
 *
 * Estaba escrito en el codigo — "Gracias por responder la encuesta." — igual
 * para una encuesta de satisfaccion que para una inscripcion a un curso. Es
 * justo el momento en que la persona espera saber que pasa ahora: si le van a
 * contestar, cuando, o adonde ir. Un agradecimiento generico desperdicia la
 * unica pantalla que se lee con atencion garantizada.
 *
 * El texto lo escribe el autor y lo lee gente que no lo conoce, asi que pasa
 * por la misma lista blanca que el resto del HTML de la encuesta.
 */
class SurveyCierreController extends Controller
{
    /** Lo que se muestra si el autor no escribe nada. */
    public const POR_DEFECTO = 'Gracias por responder la encuesta.';

    public const LARGO_MAXIMO = 300;

    public function update(Request $request, Survey $survey)
    {
        abort_unless($survey->isOwnedBy($request->user()), 403);

        $datos = $request->validate([
            'gracias' => ['nullable', 'string', 'max:'.self::LARGO_MAXIMO],
        ]);

        $texto = trim((string) ($datos['gracias'] ?? ''));

        $settings = $survey->settings_json ?? [];

        // Vacio borra la personalizacion en vez de guardar una cadena vacia:
        // asi vuelve al texto por defecto y no deja la pantalla en blanco.
        if ($texto === '') {
            unset($settings['gracias']);
        } else {
            $settings['gracias'] = SafeHtml::clean($texto);
        }

        $survey->update(['settings_json' => $settings]);

        return back()->with('success', 'Se actualizó el mensaje de cierre.');
    }
}
