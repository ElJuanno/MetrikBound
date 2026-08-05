<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Que subconjunto de respuestas se esta mirando.
 *
 * La pagina de resultados enseñaba siempre el total historico. Con doscientas
 * respuestas de dos años eso no responde a ninguna pregunta real: si algo
 * mejoro tras un cambio, si el ultimo envio funciono, si los que abandonan son
 * los que llegan de noche. Todo eso es la misma respuesta filtrada distinto.
 *
 * DOS DECISIONES QUE SOSTIENEN ESTA CLASE:
 *
 * 1. Filtrar es una condicion sobre `responses`, no un recorrido en PHP. La
 *    pagina de resultados carga los datos sin traerselos todos a memoria y hay
 *    un test que lo vigila; filtrar despues de cargar rompe eso y ademas da
 *    numeros distintos segun la pagina en la que estes.
 *
 * 2. El filtro es UNO y lo usa TODO: las cifras de cabecera, la agregacion por
 *    pregunta, la tabla de personas y el CSV. Si cada superficie lo aplicara
 *    por su cuenta, la cabecera diria 12 y el grafico 40, que es peor que no
 *    tener filtros.
 *
 * Las temporadas son las meteorologicas del hemisferio norte (invierno empieza
 * en diciembre). Es una eleccion, no una verdad: quien use esto al sur del
 * ecuador las tiene al reves, y por eso viven en una constante y no repartidas
 * por el codigo.
 */
class FiltroRespuestas
{
    /** Atajos de periodo, del mas corto al mas largo. */
    public const PERIODOS = [
        'todo' => 'Todo el tiempo',
        'hoy' => 'Hoy',
        'ayer' => 'Ayer',
        '7d' => 'Últimos 7 días',
        '30d' => 'Últimos 30 días',
        '90d' => 'Últimos 90 días',
        'mes' => 'Este mes',
        'mes_pasado' => 'El mes pasado',
        'trimestre' => 'Este trimestre',
        'ano' => 'Este año',
        'ano_pasado' => 'El año pasado',
        'personalizado' => 'Fechas concretas',
    ];

    /** Meses de cada temporada, hemisferio norte. */
    public const TEMPORADAS = [
        'invierno' => [12, 1, 2],
        'primavera' => [3, 4, 5],
        'verano' => [6, 7, 8],
        'otono' => [9, 10, 11],
    ];

    public const NOMBRE_TEMPORADA = [
        'invierno' => 'Invierno',
        'primavera' => 'Primavera',
        'verano' => 'Verano',
        'otono' => 'Otoño',
    ];

    /** Franjas horarias, por hora de entrega. */
    public const FRANJAS = [
        'madrugada' => [0, 5, 'Madrugada (00–06)'],
        'manana' => [6, 11, 'Mañana (06–12)'],
        'tarde' => [12, 19, 'Tarde (12–20)'],
        'noche' => [20, 23, 'Noche (20–24)'],
    ];

    public const DIAS = [
        1 => 'Lunes', 2 => 'Martes', 3 => 'Miércoles', 4 => 'Jueves',
        5 => 'Viernes', 6 => 'Sábado', 7 => 'Domingo',
    ];

    /** Como se agrupa la serie temporal. No filtra: cambia el detalle. */
    public const GRANULARIDADES = [
        'dia' => 'Por día',
        'semana' => 'Por semana',
        'mes' => 'Por mes',
        'trimestre' => 'Por trimestre',
        'ano' => 'Por año',
    ];

    public string $periodo = 'todo';

    public ?Carbon $desde = null;

    public ?Carbon $hasta = null;

    /** @var array<int, string> */
    public array $temporadas = [];

    /** @var array<int, int> */
    public array $diasSemana = [];

    /** @var array<int, string> */
    public array $franjas = [];

    /** registrados | anonimos | null */
    public ?string $identificacion = null;

    /** aprobados | suspensos | sin_corregir | null */
    public ?string $nota = null;

    public ?int $notaMin = null;

    public ?int $notaMax = null;

    /** movil | escritorio | null */
    public ?string $dispositivo = null;

    /** Filtro cruzado: quienes respondieron $respuestaValor en $respuestaBloque. */
    public ?string $respuestaBloque = null;

    public ?string $respuestaValor = null;

    public string $granularidad = 'dia';

    /**
     * Lee el filtro de la peticion.
     *
     * Todo lo que no se entienda se ignora en vez de fallar: un enlace copiado
     * y editado a mano no puede dejar la pagina rota.
     */
    public static function desdePeticion(Request $request): self
    {
        $f = new self;

        $periodo = (string) $request->query('periodo', 'todo');
        $f->periodo = array_key_exists($periodo, self::PERIODOS) ? $periodo : 'todo';

        $f->desde = self::fecha($request->query('desde'));
        $f->hasta = self::fecha($request->query('hasta'));

        // Fechas sueltas sin elegir el atajo: se entiende igual
        if ($f->periodo === 'todo' && ($f->desde || $f->hasta)) {
            $f->periodo = 'personalizado';
        }

        // Al reves, un rango puesto del reves no filtra nada util
        if ($f->desde && $f->hasta && $f->desde->gt($f->hasta)) {
            [$f->desde, $f->hasta] = [$f->hasta, $f->desde];
        }

        $f->temporadas = self::lista($request->query('temporada'), array_keys(self::TEMPORADAS));

        $f->diasSemana = array_map(
            'intval',
            self::lista($request->query('dia'), array_map('strval', array_keys(self::DIAS)))
        );

        $f->franjas = self::lista($request->query('franja'), array_keys(self::FRANJAS));

        $f->identificacion = self::uno($request->query('quien'), ['registrados', 'anonimos']);
        $f->nota = self::uno($request->query('nota'), ['aprobados', 'suspensos', 'sin_corregir']);
        $f->dispositivo = self::uno($request->query('dispositivo'), ['movil', 'escritorio']);

        $f->notaMin = self::porcentaje($request->query('nota_min'));
        $f->notaMax = self::porcentaje($request->query('nota_max'));

        if ($f->notaMin !== null && $f->notaMax !== null && $f->notaMin > $f->notaMax) {
            [$f->notaMin, $f->notaMax] = [$f->notaMax, $f->notaMin];
        }

        $bloque = $request->query('bloque');
        $valor = $request->query('valor');

        if (is_string($bloque) && $bloque !== '' && is_string($valor)) {
            $f->respuestaBloque = $bloque;
            $f->respuestaValor = $valor;
        }

        $granularidad = (string) $request->query('agrupar', 'dia');
        $f->granularidad = array_key_exists($granularidad, self::GRANULARIDADES) ? $granularidad : 'dia';

        return $f;
    }

    /** Nada seleccionado: la pagina enseña todo, como antes de existir esto. */
    public function vacio(): bool
    {
        return $this->rango() === [null, null]
            && $this->temporadas === []
            && $this->diasSemana === []
            && $this->franjas === []
            && $this->identificacion === null
            && $this->nota === null
            && $this->notaMin === null
            && $this->notaMax === null
            && $this->dispositivo === null
            && $this->respuestaBloque === null;
    }

    /**
     * El rango de fechas ya resuelto.
     *
     * @return array{0: ?Carbon, 1: ?Carbon}
     */
    public function rango(): array
    {
        $hoy = Carbon::today();

        return match ($this->periodo) {
            'hoy' => [$hoy->copy(), $hoy->copy()->endOfDay()],
            'ayer' => [$hoy->copy()->subDay(), $hoy->copy()->subDay()->endOfDay()],
            '7d' => [$hoy->copy()->subDays(6), $hoy->copy()->endOfDay()],
            '30d' => [$hoy->copy()->subDays(29), $hoy->copy()->endOfDay()],
            '90d' => [$hoy->copy()->subDays(89), $hoy->copy()->endOfDay()],
            'mes' => [$hoy->copy()->startOfMonth(), $hoy->copy()->endOfMonth()],
            'mes_pasado' => [
                $hoy->copy()->subMonthNoOverflow()->startOfMonth(),
                $hoy->copy()->subMonthNoOverflow()->endOfMonth(),
            ],
            'trimestre' => [$hoy->copy()->startOfQuarter(), $hoy->copy()->endOfQuarter()],
            'ano' => [$hoy->copy()->startOfYear(), $hoy->copy()->endOfYear()],
            'ano_pasado' => [
                $hoy->copy()->subYearNoOverflow()->startOfYear(),
                $hoy->copy()->subYearNoOverflow()->endOfYear(),
            ],
            // El dia final entra entero: quien elige "hasta el 12" espera que
            // cuente lo que llego el 12 a las 18:40.
            default => [
                $this->desde?->copy()->startOfDay(),
                $this->hasta?->copy()->endOfDay(),
            ],
        };
    }

    /**
     * Aplica el filtro a una consulta sobre `responses`.
     *
     * Recibe el builder y devuelve el mismo: todas las superficies de la
     * pagina lo llaman, asi que ninguna puede olvidarse una condicion.
     */
    public function aplicar($query)
    {
        [$desde, $hasta] = $this->rango();

        if ($desde) {
            $query->where('responses.completed_at', '>=', $desde);
        }

        if ($hasta) {
            $query->where('responses.completed_at', '<=', $hasta);
        }

        if ($this->temporadas !== []) {
            $meses = [];

            foreach ($this->temporadas as $t) {
                $meses = array_merge($meses, self::TEMPORADAS[$t]);
            }

            $query->whereIn(DB::raw(self::mes()), array_values(array_unique($meses)));
        }

        if ($this->diasSemana !== []) {
            // ISO: 1 lunes … 7 domingo. WEEKDAY() de MySQL da 0 para lunes, asi
            // que se suma 1 en vez de usar DAYOFWEEK(), que empieza en domingo.
            $query->whereIn(DB::raw(self::diaSemana()), $this->diasSemana);
        }

        if ($this->franjas !== []) {
            $query->where(function ($q) {
                foreach ($this->franjas as $franja) {
                    [$inicio, $fin] = self::FRANJAS[$franja];
                    $q->orWhereBetween(DB::raw(self::hora()), [$inicio, $fin]);
                }
            });
        }

        if ($this->identificacion === 'registrados') {
            $query->whereNotNull('responses.user_id');
        } elseif ($this->identificacion === 'anonimos') {
            $query->whereNull('responses.user_id');
        }

        // Las tres de nota solo tienen sentido en un examen; en una encuesta
        // normal score es null y ninguna deja pasar nada, que es lo correcto.
        if ($this->nota === 'sin_corregir') {
            $query->whereNull('responses.score');
        } elseif ($this->nota !== null) {
            $query->whereNotNull('responses.score')->where('responses.max_score', '>', 0);
        }

        if ($this->notaMin !== null) {
            $query->whereNotNull('responses.score')
                ->where('responses.max_score', '>', 0)
                ->whereRaw('responses.score / responses.max_score >= ?', [$this->notaMin / 100]);
        }

        if ($this->notaMax !== null) {
            $query->whereNotNull('responses.score')
                ->where('responses.max_score', '>', 0)
                ->whereRaw('responses.score / responses.max_score <= ?', [$this->notaMax / 100]);
        }

        if ($this->dispositivo === 'movil') {
            $query->where('responses.user_agent', 'like', '%Mobi%');
        } elseif ($this->dispositivo === 'escritorio') {
            $query->where(function ($q) {
                $q->whereNull('responses.user_agent')
                    ->orWhere('responses.user_agent', 'not like', '%Mobi%');
            });
        }

        // Filtro cruzado: quienes contestaron cierto valor a cierta pregunta.
        // Es el que convierte la pagina en algo que responde preguntas ("de
        // los que puntuaron bajo, que dijeron en la abierta").
        if ($this->respuestaBloque !== null) {
            $query->whereExists(function ($q) {
                $q->selectRaw('1')
                    ->from('answers')
                    ->whereColumn('answers.response_id', 'responses.id')
                    ->where('answers.block_id', $this->respuestaBloque)
                    ->where('answers.value', $this->respuestaValor);
            });
        }

        return $query;
    }

    /**
     * La condicion de aprobado no vive aqui: la elige el autor.
     *
     * aplicar() deja pasar cualquier entrega corregida cuando el filtro es
     * aprobados o suspensos, y el corte se aplica encima con este metodo,
     * porque el porcentaje sale de QuizGrader y no puede haber un segundo
     * numero escrito en otro sitio.
     */
    public function aplicarCorte($query, ?array $settings)
    {
        if ($this->nota !== 'aprobados' && $this->nota !== 'suspensos') {
            return $query;
        }

        $corte = QuizGrader::passMark($settings) / 100;
        $operador = $this->nota === 'aprobados' ? '>=' : '<';

        return $query->whereRaw("responses.score / responses.max_score {$operador} ?", [$corte]);
    }

    /**
     * Lo que esta puesto, en palabras, para poder quitarlo de uno en uno.
     *
     * @return array<int, array{clave: string, texto: string}>
     */
    public function activos(): array
    {
        $chips = [];
        [$desde, $hasta] = $this->rango();

        if ($this->periodo !== 'todo' && $this->periodo !== 'personalizado') {
            $chips[] = ['clave' => 'periodo', 'texto' => self::PERIODOS[$this->periodo]];
        } elseif ($desde || $hasta) {
            $chips[] = ['clave' => 'periodo', 'texto' => trim(
                ($desde ? 'desde el '.$desde->format('d/m/Y') : '').
                ($hasta ? ' hasta el '.$hasta->format('d/m/Y') : '')
            )];
        }

        foreach ($this->temporadas as $t) {
            $chips[] = ['clave' => 'temporada', 'texto' => self::NOMBRE_TEMPORADA[$t]];
        }

        foreach ($this->diasSemana as $d) {
            $chips[] = ['clave' => 'dia', 'texto' => self::DIAS[$d] ?? (string) $d];
        }

        foreach ($this->franjas as $f) {
            $chips[] = ['clave' => 'franja', 'texto' => self::FRANJAS[$f][2]];
        }

        if ($this->identificacion) {
            $chips[] = ['clave' => 'quien', 'texto' => $this->identificacion === 'registrados' ? 'Con cuenta' : 'Anónimas'];
        }

        if ($this->nota) {
            $chips[] = ['clave' => 'nota', 'texto' => match ($this->nota) {
                'aprobados' => 'Aprobadas',
                'suspensos' => 'Suspensas',
                default => 'Sin corregir',
            }];
        }

        if ($this->notaMin !== null || $this->notaMax !== null) {
            $chips[] = ['clave' => 'nota_min', 'texto' => 'Nota '.($this->notaMin ?? 0).'–'.($this->notaMax ?? 100).'%'];
        }

        if ($this->dispositivo) {
            $chips[] = ['clave' => 'dispositivo', 'texto' => $this->dispositivo === 'movil' ? 'Desde el móvil' : 'Desde escritorio'];
        }

        if ($this->respuestaBloque !== null) {
            $chips[] = ['clave' => 'bloque', 'texto' => 'Respondieron «'.$this->respuestaValor.'»'];
        }

        return $chips;
    }

    /** Expresion SQL que agrupa la serie segun la granularidad elegida. */
    public function agrupacion(): string
    {
        return match ($this->granularidad) {
            'semana' => "DATE_FORMAT(responses.completed_at, '%x-S%v')",
            'mes' => "DATE_FORMAT(responses.completed_at, '%Y-%m')",
            'trimestre' => "CONCAT(YEAR(responses.completed_at), '-T', QUARTER(responses.completed_at))",
            'ano' => 'YEAR(responses.completed_at)',
            default => 'DATE(responses.completed_at)',
        };
    }

    /** Los parametros puestos, para reconstruir la URL sin perder el filtro. */
    public function comoQuery(): array
    {
        $q = [];

        if ($this->periodo !== 'todo') {
            $q['periodo'] = $this->periodo;
        }
        if ($this->desde) {
            $q['desde'] = $this->desde->format('Y-m-d');
        }
        if ($this->hasta) {
            $q['hasta'] = $this->hasta->format('Y-m-d');
        }
        if ($this->temporadas !== []) {
            $q['temporada'] = $this->temporadas;
        }
        if ($this->diasSemana !== []) {
            $q['dia'] = $this->diasSemana;
        }
        if ($this->franjas !== []) {
            $q['franja'] = $this->franjas;
        }
        if ($this->identificacion) {
            $q['quien'] = $this->identificacion;
        }
        if ($this->nota) {
            $q['nota'] = $this->nota;
        }
        if ($this->notaMin !== null) {
            $q['nota_min'] = $this->notaMin;
        }
        if ($this->notaMax !== null) {
            $q['nota_max'] = $this->notaMax;
        }
        if ($this->dispositivo) {
            $q['dispositivo'] = $this->dispositivo;
        }
        if ($this->respuestaBloque !== null) {
            $q['bloque'] = $this->respuestaBloque;
            $q['valor'] = $this->respuestaValor;
        }
        if ($this->granularidad !== 'dia') {
            $q['agrupar'] = $this->granularidad;
        }

        return $q;
    }

    // ------------------------------------------------------------ ayudantes

    private static function mes(): string
    {
        return 'MONTH(responses.completed_at)';
    }

    private static function diaSemana(): string
    {
        return 'WEEKDAY(responses.completed_at) + 1';
    }

    private static function hora(): string
    {
        return 'HOUR(responses.completed_at)';
    }

    private static function fecha($valor): ?Carbon
    {
        if (! is_string($valor) || $valor === '') {
            return null;
        }

        try {
            $fecha = Carbon::createFromFormat('Y-m-d', $valor);
        } catch (\Throwable) {
            return null;
        }

        // Carbon es tolerante y "9999-99-99" no falla: desborda los meses y
        // devuelve una fecha lejana perfectamente valida. Solo se acepta si al
        // volver a escribirla sale la misma cadena.
        if (! $fecha || $fecha->format('Y-m-d') !== $valor) {
            return null;
        }

        return $fecha->startOfDay();
    }

    private static function porcentaje($valor): ?int
    {
        if (! is_numeric($valor)) {
            return null;
        }

        $n = (int) $valor;

        // Fuera de 0-100 se ignora en vez de acotarse. Acotar convertia basura
        // de la URL en un filtro ACTIVO: "nota_min=-40" pasaba a ser 0, y como
        // el filtro de nota exige entrega corregida, dejaba fuera todas las que
        // estaban sin corregir. Un parametro que no se entiende no puede
        // cambiar en silencio lo que se ve.
        return ($n >= 0 && $n <= 100) ? $n : null;
    }

    private static function uno($valor, array $permitidos): ?string
    {
        return is_string($valor) && in_array($valor, $permitidos, true) ? $valor : null;
    }

    /** @return array<int, string> */
    private static function lista($valor, array $permitidos): array
    {
        if (is_string($valor)) {
            $valor = explode(',', $valor);
        }

        if (! is_array($valor)) {
            return [];
        }

        $limpio = array_values(array_unique(array_filter(
            array_map(fn ($v) => is_scalar($v) ? (string) $v : '', $valor),
            fn ($v) => in_array($v, $permitidos, true)
        )));

        return $limpio;
    }
}
