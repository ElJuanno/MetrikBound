<?php

namespace App\Http\Controllers;

use App\Models\Survey;
use App\Support\AnswerFiles;
use App\Support\SurveyProjection;
use App\Support\SurveyTemplates;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class SurveyController extends Controller
{
    public function index(Request $request)
    {
        $surveys = Survey::query()
            ->where('user_id', $request->user()->id)
            ->latest()
            ->paginate(10);

        return view('surveys.index', compact('surveys'));
    }

    public function create()
    {
        return view('surveys.create');
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:2000'],
            'is_public' => ['nullable'],
            'tipo' => ['nullable', 'in:encuesta,examen'],
        ]);

        // El examen se declara al crear. Antes aparecia porque alguien habia
        // escrito un numero de puntos en el inspector: nada lo anunciaba y
        // nada lo comprobaba. Sin tipo se sigue creando una encuesta, que es
        // lo que hacia esta pantalla desde el principio.
        $esExamen = ($data['tipo'] ?? 'encuesta') === 'examen';

        $survey = Survey::create([
            'user_id' => $request->user()->id,
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'status' => 'draft',
            // Un examen identifica a quien lo hace. No es una preferencia: la
            // nota por persona, la correccion a mano y el recuento de
            // aprobados no significan nada sin saber de quien es cada entrega.
            //
            // Y sin identidad, "una entrega por persona" no se puede cumplir:
            // con respondente anonimo el guardia de duplicados compara el hash
            // de la IP, asi que en un aula o una oficina detras de un NAT el
            // primero que entrega bloquea a los demas y sus respuestas no se
            // guardan. Prometer una cosa y aplicar otra es peor que no
            // prometer nada.
            'response_mode' => $esExamen ? 'registered' : 'anonymous',
            // Salia a true para todo el mundo. Un examen que admite intentos
            // infinitos no mide nada: quien repite termina acertando.
            'allow_multiple_responses' => ! $esExamen,
            'is_public' => $request->has('is_public'),
            'visibility' => $request->has('is_public') ? 'public' : 'private',
            'share_token' => Str::uuid()->toString(),
            'builder_state' => ['v' => 2, 'page' => SurveyTemplates::defaultPage(), 'blocks' => []],
            'theme_json' => SurveyTemplates::defaultTheme(),
            'settings_json' => $esExamen
                ? SurveyTemplates::ajustesDeExamen()
                : SurveyTemplates::defaultSettings(),
        ]);

        if (! \Route::has('builder.edit')) {
            return redirect()->route('surveys.index')->with('ok', 'Encuesta creada.');
        }

        return redirect()->route('builder.edit', $survey);
    }

    public function publish(Survey $survey)
    {
        abort_unless($survey->user_id === auth()->id(), 403);

        if (empty($survey->share_token)) {
            $survey->share_token = (string) Str::uuid();
        }

        $survey->status = 'published';
        $survey->save();

        // Las tablas normalizadas son una copia derivada de builder_state.
        // Se rehacen al publicar, no en cada edicion.
        SurveyProjection::rebuild($survey);

        // Sin referer, back() cae en la portada y el aviso se pierde por el
        // camino. El editor es de donde se publica, asi que es el respaldo.
        return back(302, [], route('builder.edit', $survey))
            ->with('success', 'Encuesta publicada. El enlace ya abre para cualquiera.')
            // El enlace viaja aparte para que el aviso lo ofrezca copiable:
            // publicar y repartir el enlace son el mismo momento.
            ->with('enlacePublico', route('surveys.public.show', $survey->share_token));
    }

    /**
     * Duplica una encuesta como borrador nuevo.
     *
     * Se copia el contenido, no el historial: las respuestas y el token de
     * comparticion son de la original. Los ids de bloque SI se conservan,
     * porque son unicos dentro de una encuesta y no globalmente: regenerarlos
     * obligaria a reescribir cada condition.blockId y ahi es donde la logica
     * condicional se romperia sin avisar.
     */
    public function duplicate(Survey $survey)
    {
        abort_unless($survey->user_id === auth()->id(), 403);

        $copia = Survey::create([
            'user_id' => $survey->user_id,
            'title' => Str::limit($survey->title, 190, '').' (copia)',
            'description' => $survey->description,
            // Siempre borrador: publicar la copia es una decision de quien copia
            'status' => 'draft',
            'response_mode' => $survey->response_mode,
            'allow_multiple_responses' => $survey->allow_multiple_responses,
            'is_public' => $survey->is_public,
            'visibility' => $survey->visibility,
            'share_token' => Str::uuid()->toString(),
            'builder_state' => $survey->builder_state,
            'theme_json' => $survey->theme_json,
            'settings_json' => $survey->settings_json,
        ]);

        return redirect()
            ->route('builder.edit', $copia)
            ->with('success', 'Copia creada. Estás editando la copia.');
    }

    public function destroy(Survey $survey)
    {
        abort_unless($survey->user_id === auth()->id(), 403);

        // Las respuestas caen por la FK, pero los archivos viven en disco y
        // quedarian huerfanos ocupando lugar para siempre.
        AnswerFiles::deleteForSurvey($survey);

        $survey->delete();

        return redirect()->route('surveys.index')->with('success', 'Encuesta eliminada correctamente.');
    }

    public function createFromTemplate(Request $request)
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'template_id' => ['required', 'string'],
        ]);

        $template = SurveyTemplates::find($data['template_id']);

        if (! $template) {
            return back()->withErrors(['template_id' => 'Plantilla no encontrada.']);
        }

        // Una plantilla de examen trae las claves puestas; si ademas hubiera
        // que abrir los ajustes para declararla, entregaria un examen que no
        // corrige y eso es justo lo que no se ve al mirar la hoja.
        $esExamen = ! empty($template['examen']);

        $survey = Survey::create([
            'user_id' => $request->user()->id,
            'title' => $data['title'],
            'description' => $template['description'],
            'status' => 'draft',
            // Mismo criterio que el alta: un examen identifica a quien lo
            // hace, o "una entrega por persona" acaba siendo una por IP.
            'response_mode' => $esExamen
                ? 'registered'
                : ($template['response_mode'] ?? 'anonymous'),
            'allow_multiple_responses' => ! $esExamen,
            'is_public' => true,
            'visibility' => 'public',
            'share_token' => Str::uuid()->toString(),
            'builder_state' => [
                'v' => 2,
                'page' => SurveyTemplates::defaultPage(
                    $template['background'] ?? '#ffffff',
                    SurveyTemplates::blocks($template)
                ),
                'blocks' => SurveyTemplates::blocks($template),
            ],
            'theme_json' => SurveyTemplates::defaultTheme($template['accent'] ?? '#0f766e'),
            'settings_json' => $esExamen
                ? SurveyTemplates::ajustesDeExamen()
                : SurveyTemplates::defaultSettings(),
        ]);

        return redirect()
            ->route('builder.edit', $survey)
            ->with('success', $esExamen
                ? 'Examen creado desde plantilla. Ya trae puntos y respuestas correctas.'
                : 'Encuesta creada desde plantilla.');
    }

    /**
     * El catalogo vive en App\Support\SurveyTemplates para que el builder
     * pueda ofrecer las mismas plantillas.
     */
    public static function availableTemplates(): array
    {
        return SurveyTemplates::catalog();
    }
}
