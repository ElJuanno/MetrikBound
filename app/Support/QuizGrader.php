<?php

namespace App\Support;

/**
 * Calificacion automatica.
 *
 * Una encuesta se vuelve examen cuando settings_json.quiz.enabled esta activo.
 * Cada pregunta lleva en sus props:
 *   points   cuanto vale (0 = no puntua)
 *   correct  respuesta correcta: valor suelto o lista para las de casillas
 *   feedback texto que se muestra al corregir
 *
 * Se califica en el servidor y punto: mandar las respuestas correctas al
 * navegador para corregir ahi seria regalarlas en el HTML.
 */
class QuizGrader
{
    /**
     * La encuesta se corrige.
     *
     * Se deduce de las preguntas y no de un interruptor aparte: si alguna
     * lleva puntos y respuesta correcta, es un examen. Antes dependia de
     * settings_json.quiz.enabled, que no lo escribia nadie, asi que se podian
     * poner puntos y respuestas correctas en el editor, guardarse
     * perfectamente, y no corregirse nunca.
     *
     * El ajuste explicito sigue mandando si esta puesto, para poder apagarlo
     * aunque haya preguntas puntuadas.
     */
    public static function isQuiz(?array $settings, array $blocks = []): bool
    {
        if (isset($settings['quiz']['enabled'])) {
            return (bool) $settings['quiz']['enabled'];
        }

        return self::hasScoredQuestions($blocks);
    }

    /** Alguna pregunta cuenta para la nota. */
    public static function hasScoredQuestions(array $blocks): bool
    {
        foreach ($blocks as $block) {
            if (self::cuentaParaLaNota($block)) {
                return true;
            }
        }

        return false;
    }

    /** Suma de puntos de todo el examen, para mostrarla mientras se arma. */
    public static function totalPoints(array $blocks): float
    {
        $total = 0.0;

        foreach ($blocks as $block) {
            if (self::cuentaParaLaNota($block)) {
                $total += (float) $block['props']['points'];
            }
        }

        return $total;
    }

    /**
     * Una pregunta entra en la nota.
     *
     * Vive aparte para que grade() y hasScoredQuestions() no puedan discrepar:
     * si una dijera que cuenta y la otra que no, la encuesta se corregiria
     * sobre un maximo distinto del que se ve al armarla.
     */
    /**
     * Tipos que no se pueden comparar solos.
     *
     * "Nilo", "el Nilo" y "rio Nilo" son la misma respuesta correcta y la
     * comparacion exacta solo acierta la primera, asi que estos se corrigen a
     * mano. Cuentan para la nota igual — con clave o sin ella — porque si no
     * entraran en el maximo, dar puntos a mano produciria una nota mayor que
     * el total: score > max_score, que no significa nada.
     */
    private const TEXTO_LIBRE = ['q_text', 'q_textarea'];

    public static function esTextoLibre(string $kind): bool
    {
        return in_array($kind, self::TEXTO_LIBRE, true);
    }

    private static function cuentaParaLaNota(array $block): bool
    {
        $kind = $block['kind'] ?? '';

        if (! str_starts_with($kind, 'q_')) {
            return false;
        }

        $props = $block['props'] ?? [];

        if ((float) ($props['points'] ?? 0) <= 0) {
            return false;
        }

        // El texto libre puntuado cuenta aunque no tenga clave: lo corrige una
        // persona despues.
        if (self::esTextoLibre($kind)) {
            return true;
        }

        return isset($props['correct'])
            && $props['correct'] !== ''
            && $props['correct'] !== [];
    }

    /**
     * Hay algo que calificar de verdad.
     *
     * isQuiz() responde a "esto se declaro como examen", que es intencion.
     * Esta responde a "y ademas tiene preguntas puntuadas", que es lo unico
     * que permite poner una nota: un examen declarado y todavia vacio se
     * corregiria sobre cero y a todo el mundo le saldria 0/0.
     */
    public static function corrige(?array $settings, array $blocks): bool
    {
        return self::isQuiz($settings, $blocks) && self::hasScoredQuestions($blocks);
    }

    public static function showsScore(?array $settings): bool
    {
        return (bool) ($settings['quiz']['showScore'] ?? true);
    }

    public static function showsAnswers(?array $settings): bool
    {
        return (bool) ($settings['quiz']['showAnswers'] ?? false);
    }

    /**
     * Corrige un envio.
     *
     * @param  array  $blocks  bloques de builder_state
     * @param  array  $respuestas  valores indexados por posicion de bloque
     * @return array{score: float, max: float, detalle: array<int, array>}
     */
    public static function grade(array $blocks, array $respuestas): array
    {
        $score = 0.0;
        $max = 0.0;
        $detalle = [];

        foreach ($blocks as $index => $block) {
            $kind = $block['kind'] ?? '';

            if (! str_starts_with($kind, 'q_')) {
                continue;
            }

            if (! self::cuentaParaLaNota($block)) {
                continue;
            }

            $props = $block['props'];
            $puntos = (float) $props['points'];

            $max += $puntos;

            // El texto libre sin clave no esta mal: esta sin corregir. Marcarlo
            // como fallo diria que la respuesta es incorrecta cuando todavia no
            // la ha mirado nadie, y ademas la nota subiria despues sin
            // explicacion cuando el autor la califique.
            $sinClave = self::esTextoLibre($kind)
                && (! isset($props['correct']) || $props['correct'] === '' || $props['correct'] === []);

            $acierta = ! $sinClave
                && self::esCorrecta($kind, $props['correct'] ?? null, $respuestas[$index] ?? null);

            // Texto libre que no coincide con la clave tampoco es un fallo
            // todavia: "el Nilo" y "río Nilo" son correctas y la comparacion
            // exacta no las acierta. Quien respondio veia un ✕ sin saber que la
            // nota podia subir; ahora queda pendiente de que la mire alguien,
            // con la misma regla que usa la pantalla de correccion. Una
            // respuesta vacia si es un fallo: no hay nada que revisar.
            $escrita = trim((string) (is_array($respuestas[$index] ?? null) ? '' : ($respuestas[$index] ?? ''))) !== '';
            $pendiente = self::esTextoLibre($kind) && ! $acierta && ($sinClave || $escrita);

            if ($acierta) {
                $score += $puntos;
            }

            $detalle[$index] = [
                'block_id' => $block['id'] ?? null,
                // Sin el enunciado, la correccion es una lista de ✓ y ✕ sin
                // decir de que pregunta habla cada linea.
                'pregunta' => strip_tags((string) ($props['html'] ?? $props['label'] ?? '')),
                'correcta' => $acierta,
                'pendiente' => $pendiente,
                'puntos' => $puntos,
                'obtenidos' => $acierta ? $puntos : 0.0,
                'esperado' => $props['correct'] ?? null,
                'feedback' => $props['feedback'] ?? null,
            ];
        }

        return ['score' => $score, 'max' => $max, 'detalle' => $detalle];
    }

    private static function esCorrecta(string $kind, $esperado, $dado): bool
    {
        if ($dado === null || $dado === '' || $dado === []) {
            return false;
        }

        // Casillas: tienen que coincidir los conjuntos, no alcanza con acertar una
        if ($kind === 'q_check') {
            $esperados = array_map('strval', (array) $esperado);
            $dados = array_map('strval', is_array($dado) ? $dado : [$dado]);

            sort($esperados);
            sort($dados);

            return $esperados === $dados;
        }

        // Numericas: se comparan como numeros, para que "7" y "7.0" sean iguales
        if (in_array($kind, ['q_numeric', 'q_scale', 'q_stars', 'q_nps'], true)) {
            return is_numeric($dado) && is_numeric($esperado) && (float) $dado === (float) $esperado;
        }

        // Texto: sin distinguir mayusculas ni espacios de sobra, que es lo que
        // separa una correccion util de una que castiga por tipeo
        if (in_array($kind, ['q_text', 'q_textarea'], true)) {
            return mb_strtolower(trim((string) $dado)) === mb_strtolower(trim((string) $esperado));
        }

        return (string) $dado === (string) $esperado;
    }

    /** Porcentaje redondeado, cuidando la division por cero. */
    public static function percentage(float $score, float $max): int
    {
        return $max > 0 ? (int) round(($score / $max) * 100) : 0;
    }

    /** Nota de corte por defecto cuando el autor no elige una. */
    public const APROBADO_POR_DEFECTO = 60;

    /**
     * A partir de que porcentaje se aprueba.
     *
     * Habia dos numeros distintos y ninguno lo elegia el autor: la pantalla de
     * quien responde decia "Aprobado" desde 50 y el recuento del dueno contaba
     * aprobados desde 60. Con 55 la misma entrega estaba aprobada para una
     * mitad del producto y suspensa para la otra.
     *
     * Se acota entre 1 y 100: con 0 aprueba una hoja en blanco y por encima de
     * 100 no aprueba nadie, y las dos dejan el examen sin sentido.
     */
    public static function passMark(?array $settings): int
    {
        $valor = $settings['quiz']['passMark'] ?? null;

        if (! is_numeric($valor)) {
            return self::APROBADO_POR_DEFECTO;
        }

        return max(1, min(100, (int) $valor));
    }

    /** Unico predicado de "aprobo", para que las dos mitades no discrepen. */
    public static function aprueba(int $porcentaje, ?array $settings): bool
    {
        return $porcentaje >= self::passMark($settings);
    }
}
