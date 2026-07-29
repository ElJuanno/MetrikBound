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
    public static function isQuiz(?array $settings): bool
    {
        return (bool) ($settings['quiz']['enabled'] ?? false);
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

            $props = $block['props'] ?? [];
            $puntos = (float) ($props['points'] ?? 0);

            // Sin puntaje o sin clave de correccion, la pregunta no entra al examen
            if ($puntos <= 0 || ! isset($props['correct']) || $props['correct'] === '' || $props['correct'] === []) {
                continue;
            }

            $max += $puntos;

            $acierta = self::esCorrecta($kind, $props['correct'], $respuestas[$index] ?? null);

            if ($acierta) {
                $score += $puntos;
            }

            $detalle[$index] = [
                'block_id' => $block['id'] ?? null,
                'correcta' => $acierta,
                'puntos' => $puntos,
                'obtenidos' => $acierta ? $puntos : 0.0,
                'esperado' => $props['correct'],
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
}
