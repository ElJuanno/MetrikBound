<?php

namespace App\Http\Controllers;

use App\Models\Answer;
use App\Models\Survey;
use App\Support\Enunciado;
use App\Support\QuizGrader;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Correccion a mano.
 *
 * La correccion automatica compara el texto tal cual, sin distinguir
 * mayusculas ni espacios de sobra. Eso alcanza para una opcion elegida de una
 * lista, pero no para texto libre: nadie escribe "Nilo", "el Nilo" y "rio
 * Nilo" igual, y las tres son correctas.
 *
 * Se corrige de dos formas. update() ajusta una respuesta suelta desde la
 * pagina de resultados. corregir()/batch() son la pantalla dedicada: una
 * pregunta a la vez, todas sus respuestas en un formulario paginado y un solo
 * boton. Antes solo existia la primera, y resultados cargaba como mucho 200
 * respuestas abiertas por pregunta: a partir de la 201 no habia ninguna
 * pantalla desde la que poner una nota.
 *
 * Que queda por revisar lo decide una sola regla (ver acertadaSql()): una
 * respuesta de texto libre puntuada esta RESUELTA si coincidio con la clave o
 * si una persona la califico. Todo lo demas esta pendiente, tenga la pregunta
 * clave o no. Antes solo contaban las preguntas sin clave, asi que en el
 * examen de geografia «el Nilo» y «río Nilo» se quedaron con 0 de 3 y el
 * aviso de resultados decia que no habia nada que revisar: la correccion a
 * mano existe justo por ese caso y no cubria su propio ejemplo.
 */
class GradingController extends Controller
{
    /** Respuestas por pantalla al corregir en bloque. */
    public const POR_PAGINA = 50;

    /** Grupos en que se ordena la pantalla de correccion. */
    public const GRUPO_A_REVISAR = 0;

    public const GRUPO_ACERTADA = 1;

    public const GRUPO_EN_BLANCO = 2;

    /**
     * Pantalla de correccion: una pregunta, todas sus respuestas.
     *
     * Una pregunta por pantalla y no todas juntas porque corregir es comparar:
     * se lee la misma pregunta veinte veces seguidas y se puntua con el mismo
     * criterio. Mezclar preguntas obliga a recordar cual era el criterio de
     * cada una en cada fila.
     */
    public function corregir(Request $request, Survey $survey)
    {
        // Poner notas es escribir: colaboradores no.
        abort_unless($survey->isOwnedBy($request->user()), 403);

        $bloques = self::bloques($survey);
        $preguntas = self::preguntasCorregibles($bloques);

        $sinRevisarPorPregunta = self::sinRevisarPorPregunta($survey->id, $bloques);

        $actual = self::preguntaElegida($preguntas, $request->query('pregunta'), $sinRevisarPorPregunta);

        $respuestas = $actual === null
            ? null
            : self::respuestasDe($survey->id, $actual)
                ->paginate(self::POR_PAGINA)
                ->withQueryString()
                ->through(fn ($fila) => self::filaLegible($fila));

        return view('results.corregir', [
            'survey' => $survey,
            'preguntas' => $preguntas,
            'actual' => $actual,
            'respuestas' => $respuestas,
            'sinRevisarPorPregunta' => $sinRevisarPorPregunta,
        ]);
    }

    /**
     * Guarda muchas notas de una vez.
     *
     * El formulario entero viaja junto y la nota de cada entrega se recalcula
     * una sola vez al final. Guardar respuesta por respuesta significaba una
     * peticion y un recalculo por fila: con 250 respuestas, 250 recargas de
     * pagina para corregir una pregunta.
     *
     * "buena" es el boton «Dar por buena» de una fila: pone los puntos
     * completos de su pregunta sin que haya que escribirlos. Viaja dentro del
     * mismo formulario, asi que lo que se hubiera escrito en otras filas se
     * guarda tambien en vez de perderse.
     *
     * Con Accept: application/json contesta con la nota nueva de cada entrega
     * tocada: es lo que usa la pantalla para marcar una fila sin recargar.
     */
    public function batch(Request $request, Survey $survey)
    {
        abort_unless($survey->isOwnedBy($request->user()), 403);

        $datos = $request->validate([
            // Como mucho las de una pantalla: el formulario nunca manda mas, y
            // sin tope un envio a mano podria pedir un IN con miles de ids.
            'notas' => ['required_without:buena', 'array', 'max:'.self::POR_PAGINA],
            'notas.*' => ['nullable', 'numeric', 'min:0'],
            'buena' => ['nullable', 'integer'],
        ]);

        $notas = [];

        foreach ($datos['notas'] ?? [] as $id => $valor) {
            // Un campo vacio se deja como estaba: no es lo mismo que un 0.
            if ($valor === null || $valor === '') {
                continue;
            }

            $notas[(int) $id] = (float) $valor;
        }

        $buena = isset($datos['buena']) ? (int) $datos['buena'] : null;

        $ids = array_keys($notas);

        if ($buena !== null && ! in_array($buena, $ids, true)) {
            $ids[] = $buena;
        }

        if ($ids === []) {
            return $request->expectsJson()
                ? response()->json(['guardadas' => 0, 'filas' => [], 'pendientes' => null])
                : $this->vuelta($survey, $request);
        }

        // Las respuestas tienen que ser de ESTA encuesta: sin esto, sabiendo
        // unos ids se podrian tocar las notas de otra. Misma pareja de
        // comprobaciones que la descarga de archivos: dueno y pertenencia.
        $filas = DB::table('answers')
            ->join('responses', 'responses.id', '=', 'answers.response_id')
            ->where('responses.survey_id', $survey->id)
            ->whereIn('answers.id', $ids)
            ->select('answers.id', 'answers.response_id', 'answers.block_id', 'answers.block_index', 'answers.value')
            ->get();

        abort_unless($filas->count() === count($ids), 404);

        $bloques = self::bloques($survey);
        $preguntas = self::preguntasCorregibles($bloques);
        $errores = [];

        foreach ($filas as $fila) {
            $pregunta = self::preguntaDeLaRespuesta($preguntas, $fila->block_id, $fila->block_index);

            if ($pregunta === null) {
                $errores['notas.'.$fila->id] = 'Esta pregunta no se corrige a mano.';

                continue;
            }

            if ((int) $fila->id === $buena) {
                // En blanco no hay nada que dar por bueno: ya vale 0 y nadie
                // escribio nada que pudiera estar bien.
                if ($fila->value === null || trim((string) $fila->value) === '') {
                    $errores['notas.'.$fila->id] = 'Una respuesta en blanco no se da por buena.';

                    continue;
                }

                $notas[$fila->id] = $pregunta['puntos'];
            }

            if ($notas[$fila->id] > $pregunta['puntos']) {
                $errores['notas.'.$fila->id] = 'Esa pregunta vale '.self::numero($pregunta['puntos']).' puntos como máximo.';
            }
        }

        // Si una fila esta mal no se guarda ninguna: guardar la mitad dejaria
        // la pantalla diciendo que se guardo todo. La excepcion vuelve atras
        // con los errores y lo escrito, o contesta 422 si se pidio JSON.
        if ($errores !== []) {
            throw ValidationException::withMessages($errores);
        }

        $ahora = now();
        $entregas = $filas->pluck('response_id')->unique()->values()->all();

        DB::transaction(function () use ($filas, $notas, $ahora, $entregas) {
            foreach ($filas as $fila) {
                DB::table('answers')->where('id', $fila->id)->update([
                    'awarded_points' => $notas[$fila->id],
                    // Guardar un 0 tambien es haberla mirado: es justo lo que
                    // esta columna separa de "todavia sin corregir".
                    'graded_at' => $ahora,
                    'updated_at' => $ahora,
                ]);
            }

            $this->recalcularNotas($entregas);
        });

        if ($request->expectsJson()) {
            $notasDeEntregas = DB::table('responses')->whereIn('id', $entregas)->get(['id', 'score', 'max_score'])->keyBy('id');
            $salida = [];

            foreach ($filas as $fila) {
                $entrega = $notasDeEntregas[$fila->response_id];

                $salida[$fila->id] = [
                    'puntos' => $notas[$fila->id],
                    'nota' => (float) $entrega->score,
                    'maximo' => (float) $entrega->max_score,
                ];
            }

            $pedida = (string) $request->input('pregunta', '');

            return response()->json([
                'guardadas' => count($salida),
                'filas' => $salida,
                // Cuantas le quedan a la pregunta que se esta corrigiendo, para
                // que el contador de la cabecera no se quede en el numero viejo.
                'pendientes' => $pedida !== ''
                    ? (self::sinRevisarPorPregunta($survey->id, $bloques)[$pedida] ?? 0)
                    : null,
            ]);
        }

        // Se cuenta lo que se guardo de verdad, no las filas de la pantalla:
        // decir "se guardaron 50 notas" cuando el dueno escribio tres le hace
        // creer que reviso una pagina entera.
        $guardadas = count($filas);

        return $this->vuelta($survey, $request)
            ->with('success', $guardadas === 1
                ? 'Se guardó 1 nota.'
                : 'Se guardaron '.$guardadas.' notas.');
    }

    /**
     * Corrige una respuesta suelta, desde la pagina de resultados.
     */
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

        $ahora = now();

        DB::table('answers')->where('id', $answer->id)->update([
            'awarded_points' => (float) $datos['awarded_points'],
            'graded_at' => $ahora,
            'updated_at' => $ahora,
        ]);

        $this->recalcularNotas([$answer->response_id]);

        return back()->with('success', 'Nota actualizada.');
    }

    /**
     * Preguntas que solo puede corregir una persona.
     *
     * Son las de texto libre con puntos. QuizGrader::esTextoLibre() decide
     * cuales son, para que esta pantalla y la nota automatica no discrepen
     * sobre que preguntas entran en el maximo.
     *
     * El enunciado sale de Enunciado::mapa(): las plantillas dejan el html de
     * la pregunta vacio y ponen el texto en el encabezado numerado, y leer
     * solo html/label titulaba la pantalla «Pregunta 9».
     *
     * @return array<int, array{index:int, id:?string, clave:string, enunciado:string, puntos:float, sinClave:bool, respuesta:string}>
     */
    public static function preguntasCorregibles(array $blocks): array
    {
        $salida = [];
        $enunciados = null;

        foreach ($blocks as $index => $block) {
            $kind = $block['kind'] ?? '';
            $props = $block['props'] ?? [];
            $puntos = (float) ($props['points'] ?? 0);

            if (! QuizGrader::esTextoLibre($kind) || $puntos <= 0) {
                continue;
            }

            $enunciados ??= Enunciado::mapa($blocks);

            $respuestaCorrecta = $props['correct'] ?? null;
            $sinClave = $respuestaCorrecta === null || $respuestaCorrecta === '' || $respuestaCorrecta === [];

            $pregunta = [
                'index' => $index,
                'id' => $block['id'] ?? null,
                'enunciado' => $enunciados[$index] ?? 'Pregunta '.($index + 1),
                'puntos' => $puntos,
                // Sin clave la automatica no da veredicto y todas quedan por
                // mirar. Con clave lo dio, pero solo es definitivo cuando
                // acerto: un «no coincide» en texto libre puede ser «el Nilo».
                'sinClave' => $sinClave,
                // La clave tal como se muestra al corregir («no coincide con
                // la clave: Nilo»). Esta pantalla es solo del dueno.
                'respuesta' => $sinClave
                    ? ''
                    : (is_array($respuestaCorrecta) ? implode(', ', $respuestaCorrecta) : trim((string) $respuestaCorrecta)),
            ];

            $pregunta['clave'] = self::clave($pregunta);

            $salida[] = $pregunta;
        }

        return $salida;
    }

    /**
     * Puntos que todavia no ha mirado nadie, segun el detalle de una entrega.
     *
     * grade() marca con 'pendiente' las preguntas de texto libre sin clave.
     * Una nota provisional que no dice que es provisional es sencillamente una
     * nota mal dada: quien entrega tiene que leer cuanto le falta por revisar.
     *
     * @param  array|null  $detalle  el de QuizGrader::grade()
     */
    public static function puntosPendientes(?array $detalle): float
    {
        $total = 0.0;

        foreach ($detalle ?? [] as $fila) {
            if (! empty($fila['pendiente'])) {
                $total += (float) ($fila['puntos'] ?? 0);
            }
        }

        return $total;
    }

    /**
     * Cuantas respuestas de la encuesta siguen sin resolver.
     *
     * Resuelta = coincidio con la clave o la califico una persona. Una que la
     * automatica dio por mala queda pendiente aunque la pregunta tenga clave:
     * en texto libre, no coincidir no quiere decir estar mal.
     *
     * Las respuestas en blanco no entran: no hay nada que leer, y ya valen 0.
     */
    public static function sinRevisar(int $surveyId, array $blocks): int
    {
        $preguntas = self::preguntasCorregibles($blocks);

        if ($preguntas === []) {
            return 0;
        }

        return self::consultaSinRevisar($surveyId, $preguntas)->count();
    }

    /**
     * Lo mismo, repartido por pregunta, en una sola consulta.
     *
     * @return array<string, int> clave de la pregunta => respuestas sin resolver
     */
    public static function sinRevisarPorPregunta(int $surveyId, array $blocks): array
    {
        $preguntas = self::preguntasCorregibles($blocks);

        if ($preguntas === []) {
            return [];
        }

        $filas = self::consultaSinRevisar($surveyId, $preguntas)
            ->groupBy('answers.block_id', 'answers.block_index')
            ->selectRaw('answers.block_id as bid, answers.block_index as bidx, COUNT(*) as total')
            ->get();

        $salida = [];

        foreach ($preguntas as $pregunta) {
            $cuenta = 0;

            foreach ($filas as $fila) {
                if (self::esLaMisma($pregunta, $fila->bid, $fila->bidx)) {
                    $cuenta += (int) $fila->total;
                }
            }

            $salida[$pregunta['clave']] = $cuenta;
        }

        return $salida;
    }

    /**
     * Puntos sin revisar de cada entrega, para la tabla de personas.
     *
     * Se pide solo por las entregas de la pagina que se esta mirando: la
     * pantalla de resultados no se trae todas las respuestas a memoria y esto
     * no puede ser la excepcion.
     *
     * @param  array<int, int>  $responseIds
     * @return array<int, float> response_id => puntos
     */
    public static function puntosSinRevisarPorEntrega(int $surveyId, array $blocks, array $responseIds): array
    {
        $preguntas = self::preguntasCorregibles($blocks);

        if ($preguntas === [] || $responseIds === []) {
            return [];
        }

        $filas = self::consultaSinRevisar($surveyId, $preguntas)
            ->whereIn('answers.response_id', $responseIds)
            ->groupBy('answers.response_id', 'answers.block_id', 'answers.block_index')
            ->selectRaw('answers.response_id as rid, answers.block_id as bid, answers.block_index as bidx, COUNT(*) as total')
            ->get();

        $salida = [];

        foreach ($filas as $fila) {
            foreach ($preguntas as $pregunta) {
                if (self::esLaMisma($pregunta, $fila->bid, $fila->bidx)) {
                    $rid = (int) $fila->rid;
                    $salida[$rid] = ($salida[$rid] ?? 0) + $fila->total * $pregunta['puntos'];
                }
            }
        }

        return $salida;
    }

    /**
     * La automatica la dio por buena y nadie la toco despues.
     *
     * awarded_points > 0 sin graded_at solo lo escribe la correccion al
     * enviar, y solo cuando coincide con la clave (da todo o nada). Se lee
     * ese veredicto guardado y no se vuelve a comparar contra la clave de
     * hoy: si el autor la cambio despues, las que ya habian sacado 0 con la
     * vieja tienen que seguir apareciendo para revisarlas.
     *
     * Las entregas anteriores a awarded_points lo tienen a NULL: ahi no hay
     * veredicto guardado y se compara con la clave igual que QuizGrader
     * (minusculas, sin espacios de los bordes). Se compara en binario en
     * MySQL porque su collation ignora tildes y «rio nilo» seria igual que
     * «río nilo».
     *
     * Solo sirve con answers.value no nulo: las en blanco se filtran antes.
     *
     * @return array{0:string, 1:array<int, string>} sql y sus valores
     */
    private static function acertadaSql(array $pregunta): array
    {
        if ($pregunta['sinClave']) {
            return ['(COALESCE(answers.awarded_points, 0) > 0)', []];
        }

        $exacto = DB::connection()->getDriverName() === 'mysql'
            ? fn ($sql) => "CAST($sql AS BINARY)"
            : fn ($sql) => $sql;

        return [
            '(COALESCE(answers.awarded_points, 0) > 0 OR (answers.awarded_points IS NULL AND '
                .$exacto('LOWER(TRIM(answers.value))').' = '.$exacto('?').'))',
            [mb_strtolower($pregunta['respuesta'])],
        ];
    }

    /** Respuestas de esta encuesta, de estas preguntas, sin resolver. */
    private static function consultaSinRevisar(int $surveyId, array $preguntas)
    {
        return DB::table('answers')
            ->join('responses', 'responses.id', '=', 'answers.response_id')
            ->where('responses.survey_id', $surveyId)
            ->whereNull('answers.graded_at')
            ->whereNotNull('answers.value')
            ->where('answers.value', '<>', '')
            ->where(function ($q) use ($preguntas) {
                // Cada pregunta con su propia clave: «Nilo» es la respuesta
                // de una, no de todas.
                foreach ($preguntas as $pregunta) {
                    [$acertada, $valores] = self::acertadaSql($pregunta);

                    $q->orWhere(fn ($q) => $q
                        ->where(fn ($q) => self::apuntaA($q, [$pregunta]))
                        ->whereRaw('NOT '.$acertada, $valores));
                }
            });
    }

    /**
     * Las respuestas de una pregunta, con quien las escribio.
     *
     * Primero las que hay que mirar (la automatica no las acerto, o ya las
     * corrigio alguien), luego las que acertaron y al final las en blanco.
     * Revisar una no la cambia de grupo, asi que las filas no saltan de
     * pagina mientras se corrige.
     */
    private static function respuestasDe(int $surveyId, array $pregunta)
    {
        [$acertada, $valores] = self::acertadaSql($pregunta);

        return DB::table('answers')
            ->join('responses', 'responses.id', '=', 'answers.response_id')
            ->leftJoin('users', 'users.id', '=', 'responses.user_id')
            ->where('responses.survey_id', $surveyId)
            ->where(fn ($q) => self::apuntaA($q, [$pregunta]))
            ->select(
                'answers.id', 'answers.value', 'answers.awarded_points', 'answers.graded_at',
                'responses.id as response_id', 'responses.completed_at', 'responses.meta_json',
                'responses.score', 'responses.max_score',
                'users.name as usuario', 'users.email as correo'
            )
            ->selectRaw(
                'CASE WHEN answers.value IS NULL OR answers.value = \'\' THEN '.self::GRUPO_EN_BLANCO
                .' WHEN answers.graded_at IS NULL AND '.$acertada.' THEN '.self::GRUPO_ACERTADA
                .' ELSE '.self::GRUPO_A_REVISAR.' END as grupo',
                $valores
            )
            ->orderBy('grupo')
            // Dentro de cada grupo, por id: es el orden en que llegaron y no
            // cambia entre paginas, que es lo unico que importa al paginar.
            ->orderBy('answers.id');
    }

    /**
     * Filtra por las preguntas dadas.
     *
     * Se acepta block_id o block_index porque las respuestas viejas se
     * guardaron solo por posicion; el id estable es el que sobrevive a
     * reordenar, y por eso va primero.
     */
    private static function apuntaA($consulta, array $preguntas)
    {
        foreach ($preguntas as $pregunta) {
            if ($pregunta['id'] !== null) {
                $consulta->orWhere('answers.block_id', $pregunta['id']);
            }

            $consulta->orWhere(fn ($q) => $q
                ->whereNull('answers.block_id')
                ->where('answers.block_index', $pregunta['index']));
        }

        return $consulta;
    }

    private static function esLaMisma(array $pregunta, $blockId, $blockIndex): bool
    {
        if ($blockId !== null && $blockId !== '') {
            return $pregunta['id'] === $blockId;
        }

        return (int) $blockIndex === $pregunta['index'];
    }

    /** Como se nombra una pregunta en la URL: el id estable si lo tiene. */
    private static function clave(array $pregunta): string
    {
        return (string) ($pregunta['id'] ?? $pregunta['index']);
    }

    /**
     * Cual se corrige ahora.
     *
     * Sin eleccion explicita se abre la primera que tenga algo sin mirar: es
     * lo que se viene a hacer a esta pantalla.
     */
    private static function preguntaElegida(array $preguntas, $pedida, array $sinRevisar): ?array
    {
        foreach ($preguntas as $pregunta) {
            if ($pedida !== null && $pregunta['clave'] === (string) $pedida) {
                return $pregunta;
            }
        }

        foreach ($preguntas as $pregunta) {
            if (($sinRevisar[$pregunta['clave']] ?? 0) > 0) {
                return $pregunta;
            }
        }

        return $preguntas[0] ?? null;
    }

    private static function preguntaDeLaRespuesta(array $preguntas, $blockId, $blockIndex): ?array
    {
        foreach ($preguntas as $pregunta) {
            if (self::esLaMisma($pregunta, $blockId, $blockIndex)) {
                return $pregunta;
            }
        }

        return null;
    }

    /** Quien escribio la respuesta y en que estado esta, tal como se muestra. */
    private static function filaLegible($fila)
    {
        $meta = is_string($fila->meta_json) ? json_decode($fila->meta_json, true) : ($fila->meta_json ?? null);
        $meta = is_array($meta) ? $meta : [];

        $fila->persona = $fila->usuario
            ?? ($meta['user_name'] ?? null)
            ?? $fila->correo
            ?? ($meta['user_email'] ?? null)
            // En un examen anonimo no hay nombre y aun asi hay que poder
            // distinguir una entrega de otra para corregirlas.
            ?? 'Anónimo #'.$fila->response_id;

        $grupo = (int) $fila->grupo;

        $fila->estado = match (true) {
            $grupo === self::GRUPO_EN_BLANCO => 'en_blanco',
            $grupo === self::GRUPO_ACERTADA => 'acertada',
            $fila->graded_at !== null => 'revisada',
            default => 'pendiente',
        };

        return $fila;
    }

    /** A donde vuelve el formulario: a la misma pregunta y la misma página. */
    private function vuelta(Survey $survey, Request $request)
    {
        return redirect()->route('results.corregir', array_filter([
            'survey' => $survey->id,
            'pregunta' => $request->input('pregunta'),
            'page' => $request->input('page'),
        ], fn ($v) => $v !== null && $v !== ''));
    }

    private static function bloques(Survey $survey): array
    {
        $estado = is_array($survey->builder_state)
            ? $survey->builder_state
            : json_decode($survey->builder_state ?? '{}', true);

        return $estado['blocks'] ?? [];
    }

    /** Cuanto vale la pregunta a la que contesta esta respuesta. */
    private function puntosDeLaPregunta(Survey $survey, Answer $answer): float
    {
        $bloques = self::bloques($survey);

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
     *
     * Se hace con una sola sentencia para todas las entregas tocadas. Una por
     * fila corregida convertia un lote de 50 en 50 UPDATE mas 50 SUM, y el
     * coste crecia con lo que se corrigiera de golpe.
     *
     * @param  array<int, int>  $responseIds
     */
    /**
     * Rellena awarded_points en las entregas anteriores a esa columna.
     *
     * Esas entregas tienen la nota solo en responses.score y NULL en todas
     * sus respuestas. La nota se recalcula como SUM(awarded_points), asi que
     * corregir a mano UNA respuesta de una de ellas dejaba la nota igual a lo
     * recien escrito: un 12/12 pasaba a 0/12 al poner un cero en una sola
     * pregunta. La correccion pendiente las saca a proposito, con boton y
     * atajo de teclado, asi que estaba a un toque.
     *
     * Se reconstruyen con el corrector, pero solo si la reconstruccion
     * reproduce EXACTAMENTE la nota guardada: la nota esta congelada porque
     * la clave puede haber cambiado desde que se entrego, y en ese caso los
     * puntos por respuesta ya no son recuperables. Las que no cuadran se
     * devuelven para que su nota no se toque. Nunca se pisa un valor puesto
     * por una persona: solo se rellenan los NULL.
     *
     * @param  array<int, int>  $responseIds
     * @return array<int, int> entregas que no se pudieron reconstruir
     */
    private static function rellenarPuntosHeredados(array $responseIds): array
    {
        $heredadas = DB::table('responses')
            ->whereIn('responses.id', $responseIds)
            ->whereNotNull('responses.score')
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('answers')
                ->whereColumn('answers.response_id', 'responses.id')
                ->whereNull('answers.awarded_points'))
            ->get(['responses.id', 'responses.survey_id', 'responses.score']);

        $sinReconstruir = [];

        foreach ($heredadas as $entrega) {
            $blocks = Survey::find($entrega->survey_id)?->builder_state['blocks'] ?? [];
            $posicion = [];

            foreach ($blocks as $i => $b) {
                if (isset($b['id'])) {
                    $posicion[$b['id']] = $i;
                }
            }

            $filas = DB::table('answers')->where('response_id', $entrega->id)->get();
            $valores = [];
            $indiceDeFila = [];

            foreach ($filas as $fila) {
                $indice = $fila->block_id !== null && isset($posicion[$fila->block_id])
                    ? $posicion[$fila->block_id]
                    : $fila->block_index;

                if ($indice === null) {
                    continue;
                }

                $decodificado = json_decode((string) $fila->value, true);
                $valores[$indice] = is_array($decodificado) ? $decodificado : $fila->value;
                $indiceDeFila[$fila->id] = $indice;
            }

            $nota = QuizGrader::grade($blocks, $valores);

            if (abs($nota['score'] - (float) $entrega->score) > 0.001) {
                $sinReconstruir[] = (int) $entrega->id;

                continue;
            }

            foreach ($filas as $fila) {
                if ($fila->awarded_points !== null || ! isset($indiceDeFila[$fila->id])) {
                    continue;
                }

                $detalle = $nota['detalle'][$indiceDeFila[$fila->id]] ?? null;

                if ($detalle === null) {
                    continue; // pregunta sin puntos: no entra en la suma
                }

                DB::table('answers')->where('id', $fila->id)
                    ->update(['awarded_points' => $detalle['obtenidos']]);
            }
        }

        return $sinReconstruir;
    }

    private function recalcularNotas(array $responseIds): void
    {
        if ($responseIds === []) {
            return;
        }

        // Una entrega que no se pudo reconstruir se queda con su nota
        // congelada: recalcularla desde una suma incompleta la hundiria.
        $responseIds = array_values(array_diff($responseIds, self::rellenarPuntosHeredados($responseIds)));

        if ($responseIds === []) {
            return;
        }

        $sumas = DB::table('answers')
            ->whereIn('response_id', $responseIds)
            ->groupBy('response_id')
            ->selectRaw('response_id, COALESCE(SUM(awarded_points), 0) as total')
            ->pluck('total', 'response_id');

        $maximos = DB::table('responses')
            ->whereIn('id', $responseIds)
            ->pluck('max_score', 'id');

        $casosNota = '';
        $casosMaximo = '';
        $valoresNota = [];
        $valoresMaximo = [];

        foreach ($responseIds as $id) {
            $total = (float) ($sumas[$id] ?? 0);
            $maximo = (float) ($maximos[$id] ?? 0);

            $casosNota .= ' when ? then ?';
            $valoresNota[] = $id;
            // La nota es la suma, sin recortes. Recortarla al maximo producia
            // notas FALSAS, no truncadas: una entrega anterior a que el texto
            // libre entrara en el maximo tiene un max_score corto, y al
            // calificar el texto a mano la suma lo pasaba — el recorte la
            // dejaba justo en el maximo y la pintaba como 100%, aprobada, para
            // alguien que habia fallado otra pregunta. Ademas rompia el
            // invariante que sostiene todo esto: la nota de una persona ES la
            // suma de sus awarded_points, y no hay una segunda fuente que
            // reconciliar.
            $valoresNota[] = $total;

            $casosMaximo .= ' when ? then ?';
            $valoresMaximo[] = $id;
            // El dato viejo es el maximo, no la nota: se sube al menos hasta la
            // suma para que no quede un 12/10, que no significa nada. Solo
            // sube; una entrega coherente no se toca.
            $valoresMaximo[] = max($maximo, $total);
        }

        $enLista = implode(',', array_fill(0, count($responseIds), '?'));

        DB::update(
            "update responses set score = case id{$casosNota} end,"
            ." max_score = case id{$casosMaximo} end"
            ." where id in ({$enLista})",
            array_merge($valoresNota, $valoresMaximo, $responseIds)
        );
    }

    /** Un numero de puntos sin ceros de relleno: 2.50 se lee "2,5". */
    private static function numero(float $valor): string
    {
        return rtrim(rtrim(number_format($valor, 2, ',', ''), '0'), ',');
    }
}
