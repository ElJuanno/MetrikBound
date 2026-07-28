<?php

namespace App\Http\Controllers;

use App\Models\Survey;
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
        ]);

        $survey = Survey::create([
            'user_id' => $request->user()->id,
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'status' => 'draft',
            'response_mode' => 'anonymous',
            'allow_multiple_responses' => true,
            'is_public' => $request->has('is_public'),
            'visibility' => $request->has('is_public') ? 'public' : 'private',
            'share_token' => Str::uuid()->toString(),
            'builder_state' => ['v' => 2, 'page' => SurveyTemplates::defaultPage(), 'blocks' => []],
            'theme_json' => SurveyTemplates::defaultTheme(),
            'settings_json' => SurveyTemplates::defaultSettings(),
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

        return back()->with('success', 'Encuesta publicada correctamente.');
    }

    public function destroy(Survey $survey)
    {
        abort_unless($survey->user_id === auth()->id(), 403);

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

        $survey = Survey::create([
            'user_id' => $request->user()->id,
            'title' => $data['title'],
            'description' => $template['description'],
            'status' => 'draft',
            'response_mode' => $template['response_mode'] ?? 'anonymous',
            'allow_multiple_responses' => true,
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
            'settings_json' => SurveyTemplates::defaultSettings(),
        ]);

        return redirect()
            ->route('builder.edit', $survey)
            ->with('success', 'Encuesta creada desde plantilla.');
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
