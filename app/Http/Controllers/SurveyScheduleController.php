<?php

namespace App\Http\Controllers;

use App\Models\Survey;
use Illuminate\Http\Request;

/**
 * Ventana de respuestas: desde cuando y hasta cuando acepta.
 *
 * Las columnas starts_at y ends_at existian desde la primera migracion y
 * PublicSurveyController ya las respetaba, pero no estaban en $fillable ni
 * habia interfaz: no habia forma de fijarlas.
 */
class SurveyScheduleController extends Controller
{
    public function update(Request $request, Survey $survey)
    {
        abort_unless($survey->isOwnedBy($request->user()), 403);

        $data = $request->validate([
            'starts_at' => ['nullable', 'date'],
            // Cerrar antes de abrir dejaria la encuesta muerta sin decir por que
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
        ], [
            'ends_at.after' => 'El cierre tiene que ser posterior a la apertura.',
        ]);

        $survey->update([
            'starts_at' => $data['starts_at'] ?? null,
            'ends_at' => $data['ends_at'] ?? null,
        ]);

        return back()->with('success', 'Se actualizó la ventana de respuestas.');
    }
}
