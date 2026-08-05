<?php

namespace App\Http\Controllers;

use App\Models\Answer;
use App\Models\Response;
use App\Models\Survey;
use App\Models\SurveyView;
use App\Support\AnswerFiles;
use App\Support\AnswerValidator;
use App\Support\ConditionEvaluator;
use App\Support\QuizGrader;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PublicSurveyController extends Controller
{
    /**
     * Modos de vista previa. Solo el dueno de la encuesta puede usarlos para
     * saltarse el filtro de status=published; para cualquier otro visitante
     * una encuesta no publicada no existe.
     */
    private const PREVIEW_MODES = ['anon', 'anonymous', 'registered'];

    public function show(string $token, Request $request)
    {
        $survey = $this->resolveSurvey($token, $request);

        if ($cerrada = $this->windowResponse($survey)) {
            return $cerrada;
        }

        $this->registrarApertura($survey, $request);

        $mode = $request->get('mode');

        // Si el modo es 'registered' o la encuesta requiere registro, verificar autenticacion
        if (($mode === 'registered' || $survey->response_mode === 'registered') && ! auth()->check()) {
            // Guardar la URL de la encuesta en sesion para redirigir despues del login
            session()->put('url.intended', $request->fullUrl());

            // Mostrar vista previa con bloqueo en lugar de redirigir al login
            [$state, $nodes] = $this->buildNodes($survey);

            return view('surveys.public.registered', compact('survey', 'state', 'nodes'));
        }

        [$state, $nodes] = $this->buildNodes($survey);

        return view('surveys.public.show', compact('survey', 'state', 'nodes'));
    }

    public function submit(Request $request, string $token)
    {
        $survey = $this->resolveSurvey($token, $request);

        if ($cerrada = $this->windowResponse($survey)) {
            return $cerrada;
        }

        if ($survey->response_mode === 'registered' && ! auth()->check()) {
            return redirect()->route('login');
        }

        $answersInput = $request->input('answers', []);

        if (! is_array($answersInput)) {
            $answersInput = [];
        }

        // Los archivos no viajan en input(): se toman aparte y se validan como
        // tales antes de tocar el disco.
        $archivos = $request->file('answers', []);
        $archivos = is_array($archivos) ? array_filter($archivos) : [];

        $ipHash = hash('sha256', $request->ip());

        // El dueno probando su propia encuesta no deja rastro.
        $esPrueba = $this->esEntregaDePrueba($survey, $request);

        // Una prueba no se guarda, asi que tampoco puede chocar con el guardia
        // de duplicados: probar dos veces seguidas es lo normal, y ademas una
        // respuesta real anterior del dueno dejaria su vista previa bloqueada.
        if (! $esPrueba && ! $survey->allow_multiple_responses && $this->alreadyAnswered($survey, $ipHash)) {
            return back()->withErrors(['general' => 'Ya respondiste esta encuesta.']);
        }

        // Los bloques del builder definen el orden y el indice de cada pregunta
        $blocks = $this->builderBlocks($survey);

        // El 'required' del HTML se esquiva con curl o desactivando JS, y nada
        // comprobaba tipo, rango ni pertenencia a las opciones declaradas.
        $errores = AnswerValidator::validate($blocks, $answersInput, $archivos);

        if ($errores !== []) {
            return back()->withErrors($errores)->withInput();
        }

        // Lo escondido no se guarda: si alguien responde y luego cambia la
        // condicion, esas respuestas ya no corresponden a lo que vio.
        $respuestasPorId = ConditionEvaluator::respuestasPorBlockId($blocks, $answersInput);

        // Recien aca se escribe a disco: si la validacion rebota, no queda
        // basura de una respuesta que nunca existio. Y en una prueba no se
        // escribe nunca: el archivo quedaria en el disco privado sin ninguna
        // respuesta que lo apunte, o sea sin forma de borrarlo.
        $guardados = [];

        if (! $esPrueba) {
            foreach ($archivos as $indice => $archivo) {
                $guardados[$indice] = AnswerFiles::store($survey, $archivo);
            }
        }

        // Se corrige en el servidor: mandar la clave al navegador seria
        // regalar las respuestas en el HTML.
        // corrige() y no isQuiz(): isQuiz() responde a "se declaro como
        // examen", y desde que el alta escribe quiz.enabled eso es cierto
        // desde el primer segundo, sin una sola pregunta puntuada. Con
        // isQuiz() aqui, publicar un examen antes de poner los puntos
        // calificaba TODA entrega sobre cero — score 0, max 0 — y quien
        // respondia recibia "0%, hay que repasar" en vez del mensaje de
        // cierre. La nota no se recalcula a proposito, asi que esas filas se
        // quedaban en 0/0 para siempre y entraban en el promedio.
        $nota = QuizGrader::corrige($survey->settings_json, $blocks)
            ? QuizGrader::grade($blocks, $answersInput)
            : null;

        // La prueba del dueno se corrige igual, pero no toca la base. Guardada
        // entra en el promedio, en el recuento de aprobados y en la tabla de
        // personas, y el producto no ofrece ninguna forma de borrar una fila
        // de respuesta: el arreglo es no escribirla.
        if ($esPrueba) {
            return $this->vueltaDelEnvio($survey, $request, $nota)
                ->with('entrega_de_prueba', true);
        }

        $creada = null;

        DB::transaction(function () use ($survey, $request, $answersInput, $blocks, $ipHash, $respuestasPorId, $guardados, $nota, &$creada) {
            $meta = [];

            if (auth()->check()) {
                $user = auth()->user();
                $meta['user_name'] = $user->name ?? null;
                $meta['user_email'] = $user->email ?? null;
            }

            $response = Response::create([
                'survey_id' => $survey->id,
                'user_id' => auth()->id(),
                'anonymous_token' => auth()->check() ? null : Str::random(40),
                'ip_hash' => $ipHash,
                'user_agent' => $request->userAgent(),
                'completed_at' => now(),
                // Se guarda la nota, no solo las respuestas: la clave vive en
                // builder_state y puede cambiar, y recalcular despues daria
                // una nota distinta a la que vio quien entrego.
                'score' => $nota['score'] ?? null,
                'max_score' => $nota['max'] ?? null,
                'meta_json' => ! empty($meta) ? $meta : null,
            ]);

            $rows = [];
            $now = now();

            foreach ($blocks as $blockIndex => $block) {
                if (! str_starts_with($block['kind'] ?? '', 'q_')) {
                    continue;
                }

                $esArchivo = ($block['kind'] ?? '') === 'q_file';

                if ($esArchivo && ! isset($guardados[$blockIndex])) {
                    continue;
                }

                if (! $esArchivo && ! array_key_exists($blockIndex, $answersInput)) {
                    continue;
                }

                if (! ConditionEvaluator::evaluate($block['props']['condition'] ?? null, $respuestasPorId)) {
                    continue;
                }

                $value = $esArchivo ? $guardados[$blockIndex] : $answersInput[$blockIndex];

                if (is_array($value)) {
                    $value = json_encode($value, JSON_UNESCAPED_UNICODE);
                }

                $rows[] = [
                    'response_id' => $response->id,
                    'question_id' => null,
                    // id estable del bloque; block_index queda por compatibilidad
                    'block_id' => $block['id'] ?? null,
                    'block_index' => $blockIndex,
                    'value' => $value,
                    // Lo que dio la correccion automatica. Queda por respuesta
                    // para que el dueno pueda subirlo o bajarlo despues sin
                    // volver a comparar contra la clave.
                    'awarded_points' => $nota['detalle'][$blockIndex]['obtenidos'] ?? null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            if ($rows !== []) {
                Answer::insert($rows);
            }

            $creada = $response;
        });

        return $this->vueltaDelEnvio($survey, $request, $nota);
    }

    /**
     * A donde vuelve quien acaba de entregar.
     *
     * El modo viaja de vuelta en la URL tambien cuando hay nota: sin el, la
     * vista previa de un borrador contesta 404 al volver y quien acababa de
     * probar su examen no llegaba a ver la correccion.
     *
     * @param  array|null  $nota  resultado de QuizGrader::grade(), o null
     */
    private function vueltaDelEnvio(Survey $survey, Request $request, ?array $nota): RedirectResponse
    {
        $url = route('surveys.public.show', $survey->share_token);

        if ($request->filled('mode')) {
            $url .= '?mode='.urlencode((string) $request->get('mode'));
        }

        $vuelta = redirect($url);

        // Examen: se muestra la nota en vez de volver al formulario
        if ($nota !== null && QuizGrader::showsScore($survey->settings_json)) {
            return $vuelta->with('quiz_result', [
                'score' => $nota['score'],
                'max' => $nota['max'],
                'percentage' => QuizGrader::percentage($nota['score'], $nota['max']),
                'detalle' => QuizGrader::showsAnswers($survey->settings_json) ? $nota['detalle'] : [],
            ]);
        }

        return $vuelta->with('success', $survey->mensajeGracias());
    }

    /**
     * La entrega es una prueba del dueno y no se guarda.
     *
     * Abrir la propia encuesta con ?mode= para probarla y entregar dejaba una
     * respuesta real: contaba en el promedio, en los aprobados y en la tabla
     * de personas, sin ninguna forma de borrarla desde el producto.
     *
     * Hacen falta las dos cosas: ser el dueno Y venir por un modo de vista
     * previa. No es lo mismo que registrarApertura(), que salta al dueno
     * siempre — ahi la diferencia esta justificada: abrir la propia encuesta
     * es previsualizar casi por definicion, pero responderla puede ser de
     * verdad. En una encuesta de equipo el autor tambien contesta, y
     * descartarle la respuesta en silencio seria perder un dato real.
     *
     * Por eso lo que se arregla es el camino, no la regla: todos los enlaces
     * que el producto le ofrece al autor para mirar su encuesta llevan
     * ?mode=anonymous. Si escribe la URL limpia y contesta, cuenta, que es lo
     * correcto.
     *
     * Un tercero con ?mode= en la URL si crea su respuesta: para el eso no es
     * una prueba.
     */
    private function esEntregaDePrueba(Survey $survey, Request $request): bool
    {
        if (! auth()->check() || ! $survey->isOwnedBy(auth()->user())) {
            return false;
        }

        return in_array($request->get('mode'), self::PREVIEW_MODES, true);
    }

    /**
     * Busca la encuesta por token aplicando el filtro de publicacion salvo que
     * quien pide sea el dueno usando un modo de vista previa.
     */
    private function resolveSurvey(string $token, Request $request): Survey
    {
        $survey = Survey::where('share_token', $token)->firstOrFail();

        if ($survey->status === 'published') {
            return $survey;
        }

        $isPreview = in_array($request->get('mode'), self::PREVIEW_MODES, true);
        $isOwner = auth()->check() && (int) $survey->user_id === (int) auth()->id();

        abort_unless($isPreview && $isOwner, 404);

        return $survey;
    }

    /**
     * Devuelve la vista de cerrada, o null si la encuesta acepta respuestas.
     *
     * Antes esto era un abort(403) con texto plano: quien recibia el enlace
     * tarde veia una pagina de error, sin saber siquiera de que encuesta se
     * trataba ni cuando abria.
     */
    private function windowResponse(Survey $survey)
    {
        if ($survey->isScheduled()) {
            return response()->view('surveys.public.closed', [
                'survey' => $survey,
                'motivo' => 'todavia',
            ], 403);
        }

        if ($survey->hasClosed()) {
            return response()->view('surveys.public.closed', [
                'survey' => $survey,
                'motivo' => 'cerrada',
            ], 403);
        }

        return null;
    }

    /**
     * Anota que alguien abrio el enlace.
     *
     * Sirve para una sola cuenta: cuanta gente entro y no respondio. Sin ella
     * "3 respuestas" no distingue entre nadie abrio el enlace y el formulario
     * espanta, que piden arreglos opuestos.
     *
     * No cuenta al dueno: abre su propia encuesta cada vez que la previsualiza
     * y se llevaria la estadistica entera. Se guarda una fila por persona, no
     * por recarga, porque lo que interesa es cuanta gente distinta llego.
     */
    private function registrarApertura(Survey $survey, Request $request): void
    {
        if (auth()->check() && $survey->isOwnedBy(auth()->user())) {
            return;
        }

        $ipHash = hash('sha256', (string) $request->ip());

        // Contar una vez por persona: recargar no es volver a llegar
        $yaVisto = SurveyView::where('survey_id', $survey->id)
            ->where('ip_hash', $ipHash)
            ->exists();

        if ($yaVisto) {
            return;
        }

        SurveyView::create([
            'survey_id' => $survey->id,
            'ip_hash' => $ipHash,
            'viewed_at' => now(),
        ]);
    }

    private function alreadyAnswered(Survey $survey, string $ipHash): bool
    {
        $query = Response::where('survey_id', $survey->id);

        if (auth()->check()) {
            return $query->where('user_id', auth()->id())->exists();
        }

        return $query->where('ip_hash', $ipHash)->exists();
    }

    private function builderBlocks(Survey $survey): array
    {
        $state = is_array($survey->builder_state)
            ? $survey->builder_state
            : json_decode($survey->builder_state ?? '{}', true);

        return $state['blocks'] ?? [];
    }

    /**
     * Devuelve el estado del builder y los bloques ordenados visualmente,
     * conservando el indice original que identifica cada respuesta.
     *
     * @return array{0: array, 1: array}
     */
    private function buildNodes(Survey $survey): array
    {
        $state = is_array($survey->builder_state)
            ? $survey->builder_state
            : json_decode($survey->builder_state ?? '{}', true);

        $nodes = [];

        foreach ($state['blocks'] ?? [] as $originalIndex => $block) {
            $block['originalIndex'] = $originalIndex;
            $nodes[] = $block;
        }

        usort($nodes, function ($a, $b) {
            return [$a['y'] ?? 0, $a['x'] ?? 0] <=> [$b['y'] ?? 0, $b['x'] ?? 0];
        });

        return [$state, $nodes];
    }
}
