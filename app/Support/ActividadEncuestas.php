<?php

namespace App\Support;

use App\Models\Response;
use App\Models\SurveyView;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Lo que el panel y los dos listados saben de cada encuesta: cuantas
 * respuestas, cuantas aperturas, que tasa sale de las dos y cuando fue lo
 * ultimo que le paso.
 *
 * Vive aparte porque las tres pantallas lo necesitan igual. Antes el panel
 * ordenaba por fecha de creacion, el listado de encuestas tambien, y el de
 * resultados ni siquiera sabia cuantas aperturas tenia cada una: la encuesta
 * que acababa de recibir diez respuestas podia quedar al fondo, debajo de un
 * borrador olvidado de hace meses.
 */
class ActividadEncuestas
{
    /**
     * Hasta este numero de encuestas la lista entera viaja en la pagina y se
     * filtra en el navegador, sin recargar. Por encima, busca y pagina el
     * servidor: treinta filas compactas son dos pantallas, cien ya no.
     */
    public const LISTA_CORTA = 30;

    public const POR_PAGINA = 20;

    /** Filtros de estado que entiende el listado, en el orden en que se ofrecen. */
    public const ESTADOS = [
        'borrador' => 'Borradores',
        'publicada' => 'Publicadas',
        'programada' => 'Programadas',
        'cerrada' => 'Cerradas',
        'examen' => 'Exámenes',
    ];

    /**
     * La lista de un listado, ya filtrada, ordenada y (si es larga) paginada.
     *
     * @param  Builder  $base  las encuestas que la persona puede ver en esa pantalla
     * @return array{filas: Collection, paginador: ?LengthAwarePaginator, enNavegador: bool,
     *               total: int, visibles: int, conteos: array<string,int>, q: string, estado: ?string}
     */
    public static function listado(Builder $base, Request $request): array
    {
        $q = self::busqueda($request);
        $estado = self::estadoPedido($request);

        $total = (clone $base)->count();
        $idsExamen = self::idsExamen($base);
        $conteos = self::conteos($base, $idsExamen, $total);
        $enNavegador = $total <= self::LISTA_CORTA;

        $consulta = self::conMetricas(clone $base);

        if ($enNavegador) {
            // Viajan todas, y las que no coinciden salen con `hidden`: asi el
            // filtro que llega en la URL (o el formulario enviado sin JS) se
            // respeta, y el script puede volver a mostrarlas sin pedir nada.
            $filas = self::decorar($consulta->get(), $idsExamen)
                ->map(fn (array $f) => $f + ['coincide' => self::coincide($f, $q, $estado)]);

            return [
                'filas' => $filas,
                'paginador' => null,
                'enNavegador' => true,
                'total' => $total,
                'visibles' => $filas->where('coincide', true)->count(),
                'conteos' => $conteos,
                'q' => $q,
                'estado' => $estado,
            ];
        }

        self::filtrar($consulta, $q, $estado, $idsExamen);

        $paginador = $consulta->paginate(self::POR_PAGINA)->withQueryString();
        $filas = self::decorar(collect($paginador->items()), $idsExamen)
            ->map(fn (array $f) => $f + ['coincide' => true]);

        return [
            'filas' => $filas,
            'paginador' => $paginador,
            'enNavegador' => false,
            'total' => $total,
            'visibles' => $paginador->total(),
            'conteos' => $conteos,
            'q' => $q,
            'estado' => $estado,
        ];
    }

    /**
     * Cuantas hay en cada estado: todas, borrador, publicada, programada,
     * cerrada y examen. Examen se cruza con los demas (un examen tambien es
     * borrador o publicada), asi que no suma con ellos.
     *
     * @return array<string, int>
     */
    public static function conteosPorEstado(Builder $base): array
    {
        return self::conteos($base, self::idsExamen($base), (clone $base)->count());
    }

    /**
     * Totales de toda la lista, no solo de la pagina que se ve.
     *
     * @return array{respuestas: int, aperturas: int, conRespuestas: int}
     */
    public static function totales(Builder $base): array
    {
        return [
            'respuestas' => Response::whereIn('survey_id', (clone $base)->select('surveys.id'))->count(),
            'aperturas' => SurveyView::whereIn('survey_id', (clone $base)->select('surveys.id'))->count(),
            'conRespuestas' => (clone $base)->has('responses')->count(),
        ];
    }

    /** Las N encuestas con actividad mas reciente, para el panel. */
    public static function recientes(Builder $base, int $cuantas): Collection
    {
        $encuestas = self::conMetricas(clone $base)->limit($cuantas)->get();

        $idsExamen = self::idsExamen((clone $base)->whereIn('surveys.id', $encuestas->pluck('id')));

        return self::decorar($encuestas, $idsExamen);
    }

    /**
     * Respuestas por dia, sin huecos, terminando hoy.
     *
     * Agrupar en SQL devuelve solo los dias con respuestas; una serie sin los
     * ceros dibuja una tendencia que no existe.
     *
     * @return array<int, array{fecha: Carbon, total: int}>
     */
    public static function seriePorDia(Builder $base, int $dias, ?Carbon $hasta = null): array
    {
        $hasta = ($hasta ?? Carbon::today())->copy()->startOfDay();
        $desde = $hasta->copy()->subDays($dias - 1);

        $porFecha = Response::query()
            ->whereIn('survey_id', (clone $base)->select('surveys.id'))
            ->where('completed_at', '>=', $desde)
            ->where('completed_at', '<', $hasta->copy()->addDay())
            ->selectRaw('DATE(completed_at) as dia, COUNT(*) as total')
            ->groupBy('dia')
            ->pluck('total', 'dia');

        $serie = [];

        for ($i = 0; $i < $dias; $i++) {
            $fecha = $desde->copy()->addDays($i);
            $serie[] = ['fecha' => $fecha, 'total' => (int) ($porFecha[$fecha->toDateString()] ?? 0)];
        }

        return $serie;
    }

    /** Aperturas del enlace publico en un rango de dias que termina hoy. */
    public static function aperturasEn(Builder $base, int $dias, ?Carbon $hasta = null): int
    {
        $hasta = ($hasta ?? Carbon::today())->copy()->startOfDay();

        return SurveyView::query()
            ->whereIn('survey_id', (clone $base)->select('surveys.id'))
            ->where('viewed_at', '>=', $hasta->copy()->subDays($dias - 1))
            ->where('viewed_at', '<', $hasta->copy()->addDay())
            ->count();
    }

    /**
     * Tasa de respuesta: la misma regla que la pagina de resultados.
     *
     * Sin aperturas no hay tasa (null), y si hay respuestas sin aperturas es
     * falta de dato — la cuenta de aperturas empezo despues — no un cero.
     * Se puede responder sin quedar registrado como apertura, asi que el
     * numerador se topa en las aperturas y la tasa nunca pasa de 100.
     *
     * @return array{porcentaje: ?int, sinDatos: bool}
     */
    public static function tasa(int $respuestas, int $aperturas): array
    {
        return [
            'porcentaje' => $aperturas > 0
                ? (int) round(min($respuestas, $aperturas) / $aperturas * 100)
                : null,
            'sinDatos' => $aperturas === 0 && $respuestas > 0,
        ];
    }

    /**
     * Estado de una encuesta con la misma precedencia que x-estado-encuesta:
     * cerrada le gana a programada, porque una ventana ya vencida no se va a
     * abrir por mucho que su inicio sea futuro.
     */
    public static function estado($survey): string
    {
        if ($survey->status !== 'published') {
            return 'borrador';
        }

        if ($survey->hasClosed()) {
            return 'cerrada';
        }

        return $survey->isScheduled() ? 'programada' : 'publicada';
    }

    /** Texto comparable: sin tildes y en minusculas, igual que el filtro del navegador. */
    public static function normalizar(string $texto): string
    {
        return Str::lower(Str::ascii($texto));
    }

    // ------------------------------------------------------------------

    private static function busqueda(Request $request): string
    {
        return Str::limit(trim((string) $request->query('q', '')), 100, '');
    }

    private static function estadoPedido(Request $request): ?string
    {
        $estado = (string) $request->query('estado', '');

        return array_key_exists($estado, self::ESTADOS) ? $estado : null;
    }

    /**
     * Columnas de la fila mas sus cifras, ordenadas por ultima actividad.
     *
     * builder_state no viaja: puede pesar decenas de KB por encuesta y la
     * fila solo necesita saber si es examen, que ya sale de idsExamen().
     */
    private static function conMetricas(Builder $consulta): Builder
    {
        $ultimaRespuesta = Response::query()
            ->selectRaw('MAX(responses.completed_at)')
            ->whereColumn('responses.survey_id', 'surveys.id');

        $aperturas = SurveyView::query()
            ->selectRaw('COUNT(*)')
            ->whereColumn('survey_views.survey_id', 'surveys.id');

        return $consulta
            ->select([
                'surveys.id', 'surveys.user_id', 'surveys.title', 'surveys.status',
                'surveys.share_token', 'surveys.starts_at', 'surveys.ends_at',
                'surveys.created_at', 'surveys.updated_at',
            ])
            ->withCount('responses')
            ->selectSub($ultimaRespuesta, 'ultima_respuesta')
            ->selectSub($aperturas, 'aperturas_count')
            ->reorder()
            ->orderByRaw(self::ordenPorActividad())
            ->orderByDesc('surveys.id');
    }

    /**
     * Ultima actividad = lo mas reciente entre la ultima respuesta y el
     * ultimo cambio del autor. CASE y no GREATEST: GREATEST con un NULL
     * devuelve NULL en MySQL, y una encuesta sin respuestas se iba al fondo.
     */
    private static function ordenPorActividad(): string
    {
        $sub = '(SELECT MAX(r.completed_at) FROM responses r WHERE r.survey_id = surveys.id)';
        $edicion = 'COALESCE(surveys.updated_at, surveys.created_at)';

        return "CASE WHEN {$sub} > {$edicion} THEN {$sub} ELSE {$edicion} END DESC";
    }

    /**
     * Ids de las encuestas que son examen.
     *
     * No hay forma de preguntarlo en SQL: depende de los puntos y la clave de
     * cada bloque dentro de builder_state. Se recorre en tandas para no subir
     * a memoria todos los builder_state de golpe.
     *
     * @return array<int, true>
     */
    private static function idsExamen(Builder $base): array
    {
        $ids = [];

        (clone $base)
            ->select(['surveys.id', 'surveys.settings_json', 'surveys.builder_state'])
            ->reorder()
            ->lazyById(100, 'surveys.id', 'id')
            ->each(function ($s) use (&$ids) {
                if (QuizGrader::isQuiz($s->settings_json, $s->builder_state['blocks'] ?? [])) {
                    $ids[(int) $s->id] = true;
                }
            });

        return $ids;
    }

    /** Cuantas hay en cada estado, sobre la lista entera y sin filtrar. */
    private static function conteos(Builder $base, array $idsExamen, int $total): array
    {
        $ahora = Carbon::now();

        $fila = (clone $base)->reorder()->toBase()
            ->selectRaw("SUM(CASE WHEN COALESCE(surveys.status, '') <> 'published' THEN 1 ELSE 0 END) as borrador")
            ->selectRaw("SUM(CASE WHEN surveys.status = 'published' AND surveys.ends_at IS NOT NULL AND surveys.ends_at < ? THEN 1 ELSE 0 END) as cerrada", [$ahora])
            ->selectRaw("SUM(CASE WHEN surveys.status = 'published' AND (surveys.ends_at IS NULL OR surveys.ends_at >= ?) AND surveys.starts_at IS NOT NULL AND surveys.starts_at > ? THEN 1 ELSE 0 END) as programada", [$ahora, $ahora])
            ->first();

        $borrador = (int) ($fila->borrador ?? 0);
        $cerrada = (int) ($fila->cerrada ?? 0);
        $programada = (int) ($fila->programada ?? 0);

        return [
            'todas' => $total,
            'borrador' => $borrador,
            'publicada' => max(0, $total - $borrador - $cerrada - $programada),
            'programada' => $programada,
            'cerrada' => $cerrada,
            'examen' => count($idsExamen),
        ];
    }

    /** El mismo criterio que coincide(), en SQL, para la lista larga. */
    private static function filtrar(Builder $consulta, string $q, ?string $estado, array $idsExamen): void
    {
        if ($q !== '') {
            $consulta->where('surveys.title', 'like', '%'.addcslashes($q, '%_\\').'%');
        }

        $ahora = Carbon::now();

        match ($estado) {
            'borrador' => $consulta->where(fn ($w) => $w->where('surveys.status', '<>', 'published')->orWhereNull('surveys.status')),
            'cerrada' => $consulta->where('surveys.status', 'published')
                ->whereNotNull('surveys.ends_at')->where('surveys.ends_at', '<', $ahora),
            'programada' => $consulta->where('surveys.status', 'published')
                ->where(fn ($w) => $w->whereNull('surveys.ends_at')->orWhere('surveys.ends_at', '>=', $ahora))
                ->whereNotNull('surveys.starts_at')->where('surveys.starts_at', '>', $ahora),
            'publicada' => $consulta->where('surveys.status', 'published')
                ->where(fn ($w) => $w->whereNull('surveys.ends_at')->orWhere('surveys.ends_at', '>=', $ahora))
                ->where(fn ($w) => $w->whereNull('surveys.starts_at')->orWhere('surveys.starts_at', '<=', $ahora)),
            'examen' => $consulta->whereIn('surveys.id', array_keys($idsExamen) ?: [0]),
            default => null,
        };
    }

    private static function coincide(array $fila, string $q, ?string $estado): bool
    {
        if ($q !== '' && ! str_contains(self::normalizar($fila['survey']->title), self::normalizar($q))) {
            return false;
        }

        return match ($estado) {
            null => true,
            'examen' => $fila['examen'],
            default => $fila['estado'] === $estado,
        };
    }

    /**
     * @return Collection<int, array{survey: mixed, estado: string, examen: bool, respuestas: int,
     *                    aperturas: int, tasa: ?int, sinDatos: bool, actividad: ?Carbon, porRespuesta: bool}>
     */
    private static function decorar(Collection $encuestas, array $idsExamen): Collection
    {
        return $encuestas->map(function ($s) use ($idsExamen) {
            $respuestas = (int) $s->responses_count;
            $aperturas = (int) $s->aperturas_count;
            $tasa = self::tasa($respuestas, $aperturas);

            $ultimaRespuesta = $s->ultima_respuesta ? Carbon::parse($s->ultima_respuesta) : null;
            $edicion = $s->updated_at ?? $s->created_at;
            $porRespuesta = $ultimaRespuesta !== null && ($edicion === null || $ultimaRespuesta->gt($edicion));

            return [
                'survey' => $s,
                'estado' => self::estado($s),
                'examen' => isset($idsExamen[(int) $s->id]),
                'respuestas' => $respuestas,
                'aperturas' => $aperturas,
                'tasa' => $tasa['porcentaje'],
                'sinDatos' => $tasa['sinDatos'],
                'actividad' => $porRespuesta ? $ultimaRespuesta : $edicion,
                'porRespuesta' => $porRespuesta,
            ];
        })->values();
    }
}
