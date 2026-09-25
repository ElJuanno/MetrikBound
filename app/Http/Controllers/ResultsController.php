<?php

namespace App\Http\Controllers;

use App\Models\Answer;
use App\Models\Response;
use App\Models\Survey;
use App\Models\SurveyView;
use App\Support\AnswerFiles;
use App\Support\Enunciado;
use App\Support\FiltroRespuestas;
use App\Support\QuizGrader;
use App\Support\ResponseCsvExporter;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ResultsController extends Controller
{
    /** Maximo de puntos que se dibujan en el histograma de una escala. */
    private const MAX_SCALE_POINTS = 100;

    /** Filas por pagina en la tabla de respondentes. */
    private const RESPONSES_PER_PAGE = 50;

    /** Respuestas por lote al recorrer answers. */
    private const ANSWER_CHUNK = 2000;

    /** Respuestas abiertas que se muestran; el resto se cuenta pero no se guarda. */
    private const OPEN_SAMPLE = 200;

    /**
     * Columnas de la serie temporal cuando nadie eligio la agrupacion.
     *
     * Se busca la agrupacion mas fina que quepa en este numero. Con "por dia"
     * fijo, una encuesta de seis meses dibujaba casi doscientas columnas de
     * 2px, casi todas vacias: se veia ruido, no una tendencia.
     */
    private const COLUMNAS_AUTOMATICAS = 60;

    /** Tope cuando la agrupacion la eligio la persona: se respeta hasta aqui. */
    private const COLUMNAS_MAXIMAS = 180;

    /** Cortos y sin punto: el eje tiene poco sitio y el locale mete "mar." */
    private const MESES = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];

    /** Tipos cuya respuesta es un valor suelto y se puede usar como filtro cruzado. */
    private const FILTRABLES = ['q_radio', 'q_select', 'q_yesno', 'q_scale', 'q_numeric', 'q_stars', 'q_nps'];

    public function index()
    {
        $userId = auth()->id();

        // Propias y compartidas conmigo, en una sola lista
        $surveys = Survey::withCount('responses')
            ->where(function ($q) use ($userId) {
                $q->where('user_id', $userId)
                    ->orWhereHas('collaborators', fn ($c) => $c->where('user_id', $userId));
            })
            ->orderBy('created_at', 'desc')
            ->get();

        return view('results.index', compact('surveys'));
    }

    /**
     * Descarga de respuestas en CSV.
     *
     * El enlace de la pagina lleva el filtro que se esta mirando: descargar
     * "las de marzo" y recibir las de dos años es justo el desacuerdo entre
     * superficies que FiltroRespuestas existe para evitar. El filtro viaja
     * como segundo argumento; el exportador es quien lo aplica a su consulta.
     */
    public function export(Request $request, Survey $survey)
    {
        abort_unless($survey->isReadableBy(auth()->user()), 403);

        return ResponseCsvExporter::stream($survey, FiltroRespuestas::desdePeticion($request));
    }

    /**
     * Descarga de un adjunto.
     *
     * Los archivos viven en el disco privado: esta es la unica forma de
     * llegar a ellos, y comprueba que quien pide sea el dueno de la encuesta
     * a la que pertenece la respuesta.
     */
    public function downloadFile(Survey $survey, Answer $answer)
    {
        abort_unless($survey->isReadableBy(auth()->user()), 403);

        // La respuesta tiene que ser de ESTA encuesta: sin esto, un id ajeno
        // serviria para bajar el archivo de cualquier otra.
        abort_unless(
            $answer->response && (int) $answer->response->survey_id === (int) $survey->id,
            404
        );

        $archivo = AnswerFiles::decode($answer->value);

        abort_if($archivo === null, 404);

        return Storage::disk(AnswerFiles::disk())->download($archivo['path'], $archivo['name']);
    }

    public function show(Request $request, Survey $survey)
    {
        // Leer resultados: el dueno y sus colaboradores. Editar sigue siendo
        // solo del dueno, y eso lo cuida BuilderController.
        abort_unless($survey->isReadableBy(auth()->user()), 403);

        $ajustes = $survey->settings_json;

        // Un filtro para TODA la pagina. Cabecera, promedio, graficas, tabla
        // y CSV salen de la misma consulta base: si cada una filtrara por su
        // cuenta, la cabecera diria 12 y el grafico 40.
        $filtro = FiltroRespuestas::desdePeticion($request);

        $filtradas = function () use ($survey, $filtro, $ajustes) {
            $q = Response::query()->where('responses.survey_id', $survey->id);
            $filtro->aplicar($q);
            $filtro->aplicarCorte($q, $ajustes);

            return $q;
        };

        // Todo en SQL y sin materializar respuestas: con miles de entregas,
        // traerlas a memoria es lo que tumbaba esta pantalla.
        $totalSinFiltro = Response::where('survey_id', $survey->id)->count();
        $responseCount = $filtro->vacio() ? $totalSinFiltro : $filtradas()->count();

        $latestResponse = $filtradas()->orderByDesc('responses.completed_at')->first();

        $hasRegistered = $filtradas()
            ->where(function ($q) {
                $q->whereNotNull('responses.user_id')->orWhere('responses.meta_json', 'like', '%user_email%');
            })
            ->exists();

        $responses = $filtradas()
            ->with('user')
            ->orderByDesc('responses.completed_at')
            ->paginate(self::RESPONSES_PER_PAGE)
            ->withQueryString();

        $builderState = is_array($survey->builder_state)
            ? $survey->builder_state
            : json_decode($survey->builder_state ?? '{}', true);

        $blocks = $builderState['blocks'] ?? [];

        // Mismo criterio que al corregir la entrega: un examen declarado y sin
        // preguntas puntuadas no tiene promedio ni aprobados que enseñar, y la
        // tarjeta saldria diciendo 0% sobre 0 puntos.
        $esExamen = QuizGrader::corrige($ajustes, $blocks);

        $quiz = $esExamen ? $this->resumenExamen($filtradas, $ajustes) : null;

        // Lo que la URL pide conservar al cambiar un filtro. La agrupacion se
        // guarda aunque sea la de por defecto si alguien la eligio: si no, al
        // quitar un chip volveria la automatica y cambiaria el grafico solo.
        $consulta = $filtro->comoQuery();

        if ($request->filled('agrupar')) {
            $consulta['agrupar'] = $filtro->granularidad;
        }

        $serie = $this->serieTemporal($survey, $filtro, $filtradas, $request->filled('agrupar'), $consulta);

        // Indices de los bloques que son preguntas, en orden, y su id estable
        $questionBlockIndexes = [];
        $indexByBlockId = [];

        foreach ($blocks as $blockIndex => $block) {
            if (! str_starts_with($block['kind'] ?? '', 'q_')) {
                continue;
            }

            $questionBlockIndexes[] = $blockIndex;

            if (! empty($block['id'])) {
                $indexByBlockId[$block['id']] = $blockIndex;
            }
        }

        // Agrupar por lotes, sin materializar todas las respuestas, y con el
        // mismo filtro que la cabecera.
        $answersByBlock = $this->groupAnswersByBlock($survey->id, $questionBlockIndexes, $indexByBlockId, $filtro, $ajustes);

        $questions = collect($blocks)
            ->filter(fn ($block) => str_starts_with($block['kind'] ?? '', 'q_'))
            ->values();

        // Las plantillas dejan html vacio y ponen el enunciado en el
        // number_heading anterior: con html ?? label ?? 'Pregunta' las seis
        // tarjetas de una encuesta de plantilla se llamaban igual.
        $titulos = Enunciado::mapa($blocks);

        $stats = [];

        foreach ($questionBlockIndexes as $blockIndex) {
            $stats[] = $this->resumenPregunta(
                $blocks[$blockIndex],
                $blockIndex,
                $titulos[$blockIndex] ?? 'Pregunta',
                $answersByBlock[$blockIndex] ?? ['n' => 0, 'counts' => [], 'sum' => 0, 'sample' => []],
                $esExamen,
                $survey,
                $consulta
            );
        }

        $esDueno = $survey->isOwnedBy(auth()->user());
        $colaboradores = $esDueno ? $survey->viewers()->get() : collect();

        // Correccion a mano: cuanto queda por mirar. Sin este numero habia que
        // abrir pregunta por pregunta para descubrir si faltaba algo, y una
        // nota a medio corregir se ve igual que una terminada.
        $correccion = [
            'preguntas' => count(GradingController::preguntasCorregibles($blocks)),
            'sinRevisar' => 0,
        ];

        // Puntos sin revisar de cada entrega, solo de las que se estan
        // mostrando: esta pantalla no materializa todas las respuestas y esto
        // no puede ser la excepcion.
        $pendientesPorEntrega = [];

        if ($esDueno && $correccion['preguntas'] > 0) {
            $correccion['sinRevisar'] = GradingController::sinRevisar($survey->id, $blocks);

            $pendientesPorEntrega = GradingController::puntosSinRevisarPorEntrega(
                $survey->id,
                $blocks,
                $responses->pluck('id')->all()
            );
        }

        // Cuanta gente abrio el enlace frente a cuanta respondio. Es lo unico
        // que separa "nadie vio el enlace" de "lo vieron y se fueron": la
        // primera se arregla difundiendo y la segunda acortando la encuesta.
        //
        // Las aperturas no pasan por el filtro (no tienen nota, dispositivo
        // ni respuestas), asi que con un filtro puesto no se calcula la tasa:
        // "4 de 13" mezclaria un numero filtrado con otro que no lo esta.
        $aperturas = SurveyView::where('survey_id', $survey->id)->count();

        $tasa = [
            'aperturas' => $aperturas,
            // Las aperturas se cuentan desde que existe la tabla: una encuesta
            // anterior tiene respuestas y ninguna apertura. Mostrar "0" al
            // lado de "12 respuestas" se lee como un numero roto, no como la
            // falta de dato que es.
            'sinDatos' => $aperturas === 0 && $totalSinFiltro > 0,
            // Se puede responder sin quedar registrado como apertura (enlaces
            // viejos, anteriores a esta cuenta), asi que el minimo es 0 y no
            // un negativo que no significa nada.
            'abandonos' => max(0, $aperturas - $totalSinFiltro),
            'porcentaje' => $aperturas > 0 && $filtro->vacio()
                ? (int) round(min($totalSinFiltro, $aperturas) / $aperturas * 100)
                : null,
        ];

        $chips = $this->chips($survey, $filtro, $consulta);

        // Filtro que deja la pagina vacia: se dice cual fue. Solo se calcula
        // en ese caso, y es una cuenta por chip, no un recorrido.
        $culpables = [];

        if ($responseCount === 0 && $totalSinFiltro > 0 && ! $filtro->vacio()) {
            foreach ($chips as $chip) {
                $sin = FiltroRespuestas::desdePeticion(Request::create('/', 'GET', $chip['sin']));
                $q = Response::query()->where('responses.survey_id', $survey->id);
                $sin->aplicar($q);
                $sin->aplicarCorte($q, $ajustes);

                $culpables[] = $chip + ['quedarian' => $q->count()];
            }
        }

        $csvUrl = route('results.export', array_merge(['survey' => $survey], $filtro->comoQuery()));

        return view('results.show', compact(
            'survey', 'responses', 'stats', 'questions',
            'responseCount', 'latestResponse', 'hasRegistered', 'quiz',
            'esDueno', 'colaboradores', 'tasa', 'correccion', 'pendientesPorEntrega',
            'filtro', 'consulta', 'chips', 'culpables', 'totalSinFiltro', 'serie', 'csvUrl'
        ));
    }

    /**
     * Promedio, aprobados y como se reparten las notas, en SQL.
     */
    private function resumenExamen(\Closure $filtradas, ?array $ajustes): array
    {
        // La nota de corte la elige el autor: el 0.6 estaba escrito aqui y
        // la pantalla de quien responde usaba 50 por su cuenta, asi que un
        // 55 salia aprobado de un lado y suspenso del otro.
        $corte = QuizGrader::passMark($ajustes);

        $fila = $filtradas()
            ->whereNotNull('responses.score')
            ->toBase()
            ->selectRaw('AVG(responses.score) as promedio, MAX(responses.max_score) as maximo, COUNT(*) as total')
            ->selectRaw(
                'SUM(CASE WHEN responses.max_score > 0 AND responses.score / responses.max_score >= ? THEN 1 ELSE 0 END) as aprobados',
                [$corte / 100]
            )
            ->first();

        $maximo = (float) ($fila->maximo ?? 0);
        $promedio = (float) ($fila->promedio ?? 0);

        // Diez tramos de 10 puntos. El 100% cae en el ultimo tramo y no abre
        // un undecimo de una sola columna.
        $tramos = $filtradas()
            ->whereNotNull('responses.score')
            ->where('responses.max_score', '>', 0)
            ->toBase()
            ->selectRaw('LEAST(GREATEST(FLOOR(responses.score / responses.max_score * 10), 0), 9) as tramo, COUNT(*) as n')
            ->groupBy('tramo')
            ->pluck('n', 'tramo')
            ->all();

        $reparto = [];

        for ($i = 0; $i < 10; $i++) {
            $n = (int) ($tramos[$i] ?? 0);
            $desde = $i * 10;
            $hasta = $i === 9 ? 100 : $desde + 9;

            $reparto[] = [
                'etiqueta' => $desde.'–'.$hasta.'%',
                'corta' => $i % 2 === 0 ? (string) $desde : '',
                'n' => $n,
                'pista' => $n.' '.($n === 1 ? 'entrega' : 'entregas').' entre '.$desde.' y '.$hasta.'%',
                'href' => null,
            ];
        }

        return [
            'promedio' => round($promedio, 2),
            'maximo' => $maximo,
            'porcentaje' => QuizGrader::percentage($promedio, $maximo),
            'total' => (int) ($fila->total ?? 0),
            'aprobados' => (int) ($fila->aprobados ?? 0),
            'corte' => $corte,
            'reparto' => $reparto,
        ];
    }

    /**
     * Respuestas por periodo, con los periodos vacios incluidos.
     *
     * Sin los huecos, tres respuestas en marzo y una en septiembre se dibujan
     * como cuatro columnas seguidas: parece un ritmo constante y es lo
     * contrario.
     *
     * @return array{agrupacion: string, aviso: ?string, columnas: array<int, array>}
     */
    private function serieTemporal(Survey $survey, FiltroRespuestas $filtro, \Closure $filtradas, bool $elegida, array $consulta): array
    {
        $vacia = ['agrupacion' => $filtro->granularidad, 'aviso' => null, 'columnas' => []];

        $limites = $filtradas()
            ->whereNotNull('responses.completed_at')
            ->toBase()
            ->selectRaw('MIN(responses.completed_at) as primera, MAX(responses.completed_at) as ultima')
            ->first();

        if (! $limites || $limites->primera === null) {
            return $vacia;
        }

        // El eje va del principio del periodo elegido (si hay uno) al final;
        // si el periodo acaba en el futuro ("este mes"), se corta hoy: los
        // dias que aun no han pasado no son dias sin respuestas.
        [$desde, $hasta] = $filtro->rango();
        $inicio = ($desde ?? Carbon::parse($limites->primera))->copy()->startOfDay();
        $fin = ($hasta ?? Carbon::parse($limites->ultima))->copy()->startOfDay();

        if ($fin->gt(Carbon::today()) && Carbon::parse($limites->ultima)->lte(Carbon::now())) {
            $fin = Carbon::today();
        }

        $orden = array_keys(FiltroRespuestas::GRANULARIDADES);
        $aviso = null;

        if (! $elegida) {
            // La mas fina que quepa
            foreach ($orden as $g) {
                $filtro->granularidad = $g;

                if ($this->cubetas($g, $inicio, $fin, self::COLUMNAS_AUTOMATICAS) !== null) {
                    break;
                }
            }
        } else {
            $pedida = $filtro->granularidad;

            foreach (array_slice($orden, array_search($pedida, $orden, true)) as $g) {
                $filtro->granularidad = $g;

                if ($this->cubetas($g, $inicio, $fin, self::COLUMNAS_MAXIMAS) !== null) {
                    break;
                }
            }

            if ($filtro->granularidad !== $pedida) {
                $aviso = mb_strtolower(FiltroRespuestas::GRANULARIDADES[$pedida]).' saldrían más de '
                    .self::COLUMNAS_MAXIMAS.' columnas; se agrupa '
                    .mb_strtolower(FiltroRespuestas::GRANULARIDADES[$filtro->granularidad]).'.';
            }
        }

        $cubetas = $this->cubetas($filtro->granularidad, $inicio, $fin, PHP_INT_MAX) ?? [];

        $conteos = $filtradas()
            ->whereNotNull('responses.completed_at')
            ->toBase()
            ->selectRaw($filtro->agrupacion().' as periodo, COUNT(*) as n')
            ->groupBy('periodo')
            ->pluck('n', 'periodo')
            ->all();

        $columnas = [];
        $total = count($cubetas);
        $cada = max(1, (int) ceil($total / 8));

        $i = 0;

        foreach ($cubetas as $clave => $c) {
            $n = (int) ($conteos[$clave] ?? 0);

            // Pinchar una columna filtra a ese periodo: es la forma natural
            // de preguntar "que dijeron los de esa semana".
            $href = $n > 0
                ? route('results.show', array_merge(['survey' => $survey], array_diff_key($consulta, ['periodo' => 1, 'desde' => 1, 'hasta' => 1]), [
                    'periodo' => 'personalizado',
                    'desde' => $c['inicio']->format('Y-m-d'),
                    'hasta' => $c['fin']->format('Y-m-d'),
                ]))
                : null;

            $columnas[] = [
                'etiqueta' => $c['etiqueta'],
                // El eje enseña unas pocas fechas; todas estan en el tooltip
                // y en la lista legible.
                'corta' => ($i % $cada === 0 || $i === $total - 1) ? $c['corta'] : '',
                'n' => $n,
                'pista' => $c['etiqueta'].': '.$n.' '.($n === 1 ? 'respuesta' : 'respuestas'),
                'href' => $href,
            ];

            $i++;
        }

        // Si la ultima etiqueta y la penultima marcada quedan pegadas se
        // pisan: se deja solo la ultima.
        for ($j = $total - 2; $j >= max(0, $total - $cada); $j--) {
            if ($columnas[$j]['corta'] !== '' && $total - 1 - $j < max(2, (int) ceil($cada / 2))) {
                $columnas[$j]['corta'] = '';
            }
        }

        return ['agrupacion' => $filtro->granularidad, 'aviso' => $aviso, 'columnas' => $columnas];
    }

    /**
     * Los periodos entre dos fechas, con la misma clave que da el SQL de
     * FiltroRespuestas::agrupacion(). Null si pasan de $tope.
     *
     * @return array<string, array{etiqueta: string, corta: string, inicio: Carbon, fin: Carbon}>|null
     */
    private function cubetas(string $g, Carbon $inicio, Carbon $fin, int $tope): ?array
    {
        $salida = [];

        $cursor = match ($g) {
            'semana' => $inicio->copy()->startOfWeek(Carbon::MONDAY),
            'mes' => $inicio->copy()->startOfMonth(),
            'trimestre' => $inicio->copy()->startOfQuarter(),
            'ano' => $inicio->copy()->startOfYear(),
            default => $inicio->copy(),
        };

        while ($cursor->lte($fin)) {
            if (count($salida) >= $tope) {
                return null;
            }

            $mes = self::MESES[$cursor->month - 1];

            [$clave, $etiqueta, $corta, $hasta] = match ($g) {
                // %x-S%v de MySQL: año ISO de la semana y numero con dos cifras
                'semana' => [
                    $cursor->format('o-\SW'),
                    'Semana del '.$cursor->day.' '.$mes.' '.$cursor->year,
                    $cursor->day.' '.$mes,
                    $cursor->copy()->endOfWeek(Carbon::SUNDAY),
                ],
                'mes' => [$cursor->format('Y-m'), ucfirst($mes).' '.$cursor->year, $mes, $cursor->copy()->endOfMonth()],
                'trimestre' => [
                    $cursor->year.'-T'.$cursor->quarter,
                    'T'.$cursor->quarter.' '.$cursor->year,
                    'T'.$cursor->quarter.' '.substr((string) $cursor->year, 2),
                    $cursor->copy()->endOfQuarter(),
                ],
                'ano' => [(string) $cursor->year, (string) $cursor->year, (string) $cursor->year, $cursor->copy()->endOfYear()],
                default => [$cursor->format('Y-m-d'), $cursor->day.' '.$mes.' '.$cursor->year, $cursor->day.' '.$mes, $cursor->copy()],
            };

            $salida[$clave] = ['etiqueta' => $etiqueta, 'corta' => $corta, 'inicio' => $cursor->copy(), 'fin' => $hasta];

            $cursor = match ($g) {
                'semana' => $cursor->copy()->addWeek(),
                'mes' => $cursor->copy()->addMonthNoOverflow(),
                'trimestre' => $cursor->copy()->addQuarterNoOverflow(),
                'ano' => $cursor->copy()->addYear(),
                default => $cursor->copy()->addDay(),
            };
        }

        return $salida;
    }

    /**
     * Lo que la vista necesita de una pregunta: su titulo, cuantas
     * respuestas, y los datos con la forma que pide su grafica.
     */
    private function resumenPregunta(array $block, int $blockIndex, string $titulo, array $resumen, bool $esExamen, Survey $survey, array $consulta): array
    {
        $kind = $block['kind'] ?? '';
        $props = $block['props'] ?? [];

        $stat = [
            'index' => $blockIndex,
            'block_id' => $block['id'] ?? null,
            'kind' => $kind,
            'question' => $titulo,
            'total_responses' => $resumen['n'],
            'data' => [],
            'forma' => 'lista',
        ];

        if (in_array($kind, ['q_radio', 'q_select', 'q_yesno'], true)) {
            $options = $kind === 'q_yesno' ? ['Sí', 'No'] : ($props['options'] ?? []);

            $stat['data'] = $this->buildDistribution($options, $resumen['counts'], $stat['total_responses']);
            $stat['forma'] = 'barras';
        } elseif ($kind === 'q_check') {
            $options = $props['options'] ?? [];
            $counts = [];

            // Se decodifica una vez por valor distinto y se multiplica
            foreach ($resumen['counts'] as $raw => $veces) {
                foreach ($this->decodeMultiValue($raw) as $value) {
                    $counts[$value] = ($counts[$value] ?? 0) + $veces;
                }
            }

            // Porcentaje sobre el total de respuestas, no de selecciones
            $stat['data'] = $this->buildDistribution($options, $counts, $stat['total_responses']);
            $stat['forma'] = 'barras';
        } elseif ($kind === 'q_matrix') {
            // valor = {indiceDeFila: columnaElegida}
            $cols = $props['options'] ?? [];
            $rows = $props['rows'] ?? [];
            $counts = [];

            foreach ($resumen['counts'] as $raw => $veces) {
                $decoded = json_decode($raw, true);

                if (! is_array($decoded)) {
                    continue;
                }

                foreach ($decoded as $rowIndex => $col) {
                    $label = ($rows[$rowIndex] ?? "Fila {$rowIndex}").': '.$col;
                    $counts[$label] = ($counts[$label] ?? 0) + $veces;
                }
            }

            $labels = [];
            foreach ($rows as $row) {
                foreach ($cols as $col) {
                    $labels[] = $row.': '.$col;
                }
            }

            $stat['data'] = $this->buildDistribution($labels, $counts, $stat['total_responses']);
            $stat['forma'] = 'barras';
        } elseif ($kind === 'q_ranking') {
            // valor = {indiceDeOpcion: posicion}. Se agrega por conteo de
            // Borda: la primera posicion suma n puntos, la ultima 1.
            $options = $props['options'] ?? [];
            $total = count($options);
            $points = [];

            foreach ($resumen['counts'] as $raw => $veces) {
                $decoded = json_decode($raw, true);

                if (! is_array($decoded)) {
                    continue;
                }

                foreach ($decoded as $optIndex => $position) {
                    $label = $options[$optIndex] ?? "Opción {$optIndex}";
                    $points[$label] = ($points[$label] ?? 0) + $veces * max(0, $total - (int) $position + 1);
                }
            }

            $maxPoints = $points ? max($points) : 0;

            $stat['data'] = array_map(fn ($label) => [
                'label' => $label,
                'count' => $points[$label] ?? 0,
                'percentage' => $maxPoints > 0 ? round((($points[$label] ?? 0) / $maxPoints) * 100, 1) : 0,
            ], $options);
            $stat['forma'] = 'barras';
            $stat['unidad'] = 'pts';
        } elseif (in_array($kind, ['q_scale', 'q_numeric', 'q_stars', 'q_nps'], true)) {
            [$min, $max] = $this->scaleRange($kind, $props);

            $counts = [];

            foreach ($resumen['counts'] as $raw => $veces) {
                $counts[(int) $raw] = ($counts[(int) $raw] ?? 0) + $veces;
            }

            // Tope defensivo: props corruptas no deben generar un histograma gigante
            $scale = range($min, min(max($min, $max), $min + self::MAX_SCALE_POINTS));

            $stat['data'] = $this->buildDistribution(
                array_map('strval', $scale),
                $this->stringKeys($counts),
                $stat['total_responses']
            );

            $stat['average'] = $stat['total_responses'] > 0
                ? round($resumen['sum'] / $stat['total_responses'], 2)
                : 0;
            $stat['min'] = $scale[0];
            $stat['max'] = end($scale);
            $stat['forma'] = 'histograma';

            // NPS: promotores (9-10) menos detractores (0-6), en puntos.
            if ($kind === 'q_nps' && $stat['total_responses'] > 0) {
                $promotores = ($counts[9] ?? 0) + ($counts[10] ?? 0);
                $detractores = 0;

                for ($v = 0; $v <= 6; $v++) {
                    $detractores += $counts[$v] ?? 0;
                }

                $stat['nps'] = (int) round(($promotores - $detractores) / $stat['total_responses'] * 100);
            }
        } else {
            // Preguntas abiertas: se muestran las primeras OPEN_SAMPLE.
            // El total sigue siendo el real, no el de la muestra.
            $stat['data'] = $resumen['sample'];
            $stat['truncated'] = $resumen['n'] > count($resumen['sample']);
        }

        // Filtro cruzado: pinchar una opcion enseña solo a quienes la
        // eligieron, en toda la pagina. Solo donde la respuesta es un valor
        // suelto; en casillas, matriz y ranking el valor es un JSON y no se
        // puede comparar por igualdad.
        if (in_array($kind, self::FILTRABLES, true) && ! empty($block['id'])) {
            foreach ($stat['data'] as &$fila) {
                $fila['href'] = ($fila['count'] ?? 0) > 0
                    ? route('results.show', array_merge(['survey' => $survey], $consulta, [
                        'bloque' => $block['id'],
                        'valor' => (string) $fila['label'],
                    ])).'#pregunta-'.$blockIndex
                    : null;
            }
            unset($fila);
        }

        // El texto libre no se puede comparar letra a letra: si la pregunta
        // puntua, el dueno tiene que poder ajustar cada respuesta a mano.
        $stat['points'] = (float) ($props['points'] ?? 0);
        $stat['correccion_manual'] = $esExamen
            && $stat['points'] > 0
            && in_array($kind, ['q_text', 'q_textarea'], true);

        // Sin clave, la correccion del servidor no dio veredicto: esas
        // respuestas estan sin mirar, no falladas. Con clave si lo dio, y
        // lo que queda es ajustarlo, no revisarlo.
        $stat['sin_clave'] = ! isset($props['correct'])
            || $props['correct'] === ''
            || $props['correct'] === [];

        return $stat;
    }

    /**
     * Los filtros puestos, cada uno con la URL que lo quita y deja el resto.
     *
     * @return array<int, array{clave: string, texto: string, url: string, sin: array}>
     */
    private function chips(Survey $survey, FiltroRespuestas $filtro, array $consulta): array
    {
        // Las claves que son listas pueden dar varios chips (dos temporadas):
        // cada chip quita SU valor, en el mismo orden en que activos() los da.
        $listas = [
            'temporada' => $filtro->temporadas,
            'dia' => $filtro->diasSemana,
            'franja' => $filtro->franjas,
        ];
        $vistos = [];
        $salida = [];

        foreach ($filtro->activos() as $chip) {
            $clave = $chip['clave'];
            $sin = $consulta;

            if (isset($listas[$clave])) {
                $i = $vistos[$clave] = ($vistos[$clave] ?? -1) + 1;
                $valor = $listas[$clave][$i] ?? null;
                $resto = array_values(array_filter(
                    (array) ($sin[$clave] ?? []),
                    fn ($v) => (string) $v !== (string) $valor
                ));

                if ($resto === []) {
                    unset($sin[$clave]);
                } else {
                    $sin[$clave] = $resto;
                }
            } else {
                $juntas = match ($clave) {
                    'periodo' => ['periodo', 'desde', 'hasta'],
                    'nota_min' => ['nota_min', 'nota_max'],
                    'bloque' => ['bloque', 'valor'],
                    default => [$clave],
                };

                foreach ($juntas as $k) {
                    unset($sin[$k]);
                }
            }

            $salida[] = $chip + [
                'url' => route('results.show', array_merge(['survey' => $survey], $sin)),
                'sin' => $sin,
            ];
        }

        return $salida;
    }

    /**
     * Resume las respuestas por bloque SIN guardar una fila por answer.
     *
     * Relaciona cada respuesta con su bloque de pregunta en tres niveles, del
     * mas confiable al menos:
     *   1. block_id  - id estable del bloque; sobrevive a reordenar y borrar.
     *   2. block_index - posicional: se rompe si se reordenan preguntas.
     *   3. ordinal   - respuestas viejas sin ninguna de las dos columnas; solo
     *      aproximado, porque una pregunta salteada no genera fila.
     *
     * Por bloque devuelve:
     *   n       total de respuestas no vacias
     *   counts  valor => veces (acotado por valores distintos)
     *   sum     suma numerica, para promedios
     *   sample  primeras filas crudas, solo para preguntas abiertas
     *
     * El filtro se aplica al join con responses: es la misma condicion que la
     * cabecera, asi que las barras suman lo que dice arriba.
     */
    private function groupAnswersByBlock(int $surveyId, array $questionBlockIndexes, array $indexByBlockId, FiltroRespuestas $filtro, ?array $ajustes): array
    {
        $grouped = [];

        // El respaldo ordinal necesita saber cuantas answers vimos de cada
        // respuesta. Se lleva fuera del lote porque chunkById ordena por id y
        // las answers de una misma respuesta se insertan juntas.
        $ordinalPorRespuesta = [];

        // Se filtra por el join en vez de con whereIn(subconsulta): con
        // whereIn, cada lote volvia a resolver la subconsulta entera.
        // DB::table en vez de Eloquent: hidratar 18.000 modelos costaba mas
        // que la consulta misma. Aca solo se leen columnas.
        $consulta = DB::table('answers')
            ->join('responses', 'responses.id', '=', 'answers.response_id')
            ->where('responses.survey_id', $surveyId);

        $filtro->aplicar($consulta);
        $filtro->aplicarCorte($consulta, $ajustes);

        $consulta
            ->select('answers.id', 'answers.response_id', 'answers.block_id',
                'answers.block_index', 'answers.value', 'answers.awarded_points',
                'answers.graded_at', 'responses.completed_at')
            ->orderBy('answers.id')
            ->chunkById(self::ANSWER_CHUNK, function ($answers) use (&$grouped, &$ordinalPorRespuesta, $questionBlockIndexes, $indexByBlockId) {
                foreach ($answers as $answer) {
                    $ordinal = $ordinalPorRespuesta[$answer->response_id] ?? 0;
                    $ordinalPorRespuesta[$answer->response_id] = $ordinal + 1;

                    if ($answer->block_id !== null && isset($indexByBlockId[$answer->block_id])) {
                        $blockIndex = $indexByBlockId[$answer->block_id];
                    } elseif ($answer->block_index !== null) {
                        $blockIndex = $answer->block_index;
                    } else {
                        $blockIndex = $questionBlockIndexes[$ordinal] ?? null;
                    }

                    if ($blockIndex === null || $answer->value === null || $answer->value === '') {
                        continue;
                    }

                    if (! isset($grouped[$blockIndex])) {
                        $grouped[$blockIndex] = ['n' => 0, 'counts' => [], 'sum' => 0, 'sample' => []];
                    }

                    $g = &$grouped[$blockIndex];
                    $g['n']++;
                    $g['counts'][$answer->value] = ($g['counts'][$answer->value] ?? 0) + 1;
                    $g['sum'] += (int) $answer->value;

                    if (count($g['sample']) < self::OPEN_SAMPLE) {
                        $g['sample'][] = [
                            'value' => $answer->value,
                            'answer_id' => $answer->id,
                            'response_id' => $answer->response_id,
                            'awarded_points' => $answer->awarded_points,
                            // Sin esto, una respuesta corregida con 0 y otra que
                            // nadie ha mirado se dibujan igual.
                            'graded_at' => $answer->graded_at,
                            'date' => $answer->completed_at,
                        ];
                    }

                    unset($g);
                }
            }, 'answers.id', 'id');

        return $grouped;
    }

    /**
     * @return array<int, array{label: string, count: int, percentage: float}>
     */
    private function buildDistribution(array $labels, array $counts, int $total): array
    {
        $data = [];

        foreach ($labels as $label) {
            $count = $counts[$label] ?? 0;

            $data[] = [
                'label' => $label,
                'count' => $count,
                'percentage' => $total > 0 ? round(($count / $total) * 100, 1) : 0,
            ];
        }

        return $data;
    }

    private function decodeMultiValue($value): array
    {
        if (is_string($value) && (str_starts_with($value, '[') || str_starts_with($value, '{'))) {
            $decoded = json_decode($value, true);

            return is_array($decoded) ? $decoded : [];
        }

        return [$value];
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function scaleRange(string $kind, array $props): array
    {
        return match ($kind) {
            'q_stars' => [1, (int) ($props['stars'] ?? 5)],
            'q_numeric' => [(int) ($props['min'] ?? 1), (int) ($props['max'] ?? 10)],
            'q_nps' => [0, 10],
            default => [(int) ($props['min'] ?? 1), (int) ($props['max'] ?? 5)],
        };
    }

    private function stringKeys(array $counts): array
    {
        $out = [];

        foreach ($counts as $key => $value) {
            $out[(string) $key] = $value;
        }

        return $out;
    }
}
