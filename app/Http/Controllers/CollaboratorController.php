<?php

namespace App\Http\Controllers;

use App\Models\Survey;
use App\Models\SurveyCollaborator;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * Colaboradores de una encuesta: acceso de SOLO LECTURA a los resultados.
 *
 * Administrar la lista es exclusivo del dueno. Un colaborador no puede
 * invitar a otros: si pudiera, el dueno perderia el control de quien ve las
 * respuestas sin enterarse.
 */
class CollaboratorController extends Controller
{
    public function store(Request $request, Survey $survey)
    {
        abort_unless($survey->isOwnedBy($request->user()), 403);

        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
        ]);

        $invitado = User::where('email', $data['email'])->first();

        if (! $invitado) {
            return back()->withErrors([
                'email' => 'No hay ninguna cuenta con ese correo. La persona tiene que registrarse primero.',
            ]);
        }

        if ($survey->isOwnedBy($invitado)) {
            return back()->withErrors(['email' => 'Ya sos la dueña o el dueño de esta encuesta.']);
        }

        SurveyCollaborator::firstOrCreate(
            ['survey_id' => $survey->id, 'user_id' => $invitado->id],
            ['role' => 'viewer', 'created_at' => now()]
        );

        return back()->with('success', $invitado->name.' ya puede ver los resultados.');
    }

    public function destroy(Request $request, Survey $survey, User $user)
    {
        abort_unless($survey->isOwnedBy($request->user()), 403);

        SurveyCollaborator::where('survey_id', $survey->id)
            ->where('user_id', $user->id)
            ->delete();

        return back()->with('success', 'Se quitó el acceso.');
    }
}
