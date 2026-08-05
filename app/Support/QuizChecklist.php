<?php

namespace App\Support;

/**
 * Lo que le falta a un examen antes de repartir el enlace.
 *
 * El examen no existia como objeto del producto: era el efecto colateral de
 * haber escrito un numero en el inspector. Nadie comprobaba nada, y los fallos
 * que se pagan son justo los que no se ven al mirar la hoja — una pregunta con
 * puntos y sin clave no acierta nadie jamas, y una clave "5 estrellas" en una
 * pregunta de 1 a 5 tampoco.
 *
 * Gemelo de resources/js/builder/examen.js. Los dos leen
 * tests/fixtures/quiz-checklist.json, asi que si uno se separa del otro falla
 * solo su suite y eso dice que mitad se movio.
 *
 * Avisa, no bloquea: publicar un borrador a medias es una decision del autor,
 * y bloquear la unica accion que cierra el trabajo es peor que el aviso.
 *
 * Cualquier cambio aqui debe replicarse en resources/js/builder/examen.js.
 */
class QuizChecklist
{
    /** Tipos cuya clave tiene un dominio conocido y comprobable. */
    private const CON_OPCIONES = ['q_radio', 'q_check', 'q_select'];

    private const NUMERICOS = ['q_scale', 'q_stars', 'q_numeric'];

    /**
     * Revisa el examen y devuelve los avisos, del mas grave al menos.
     *
     * @param  array  $blocks  bloques de builder_state
     * @param  array|null  $settings  settings_json de la encuesta
     * @return array<int, array{codigo: string, blockId: ?string, pregunta: string, mensaje: string, gravedad: string}>
     */
    public static function revisar(array $blocks, ?array $settings = null): array
    {
        $avisos = [];

        $declarado = (bool) ($settings['quiz']['enabled'] ?? false);
        $puntuadas = 0;

        foreach ($blocks as $block) {
            $kind = (string) ($block['kind'] ?? '');

            if (! str_starts_with($kind, 'q_')) {
                continue;
            }

            $props = $block['props'] ?? [];
            $puntos = (float) ($props['points'] ?? 0);

            if ($puntos <= 0) {
                continue;
            }

            $puntuadas++;

            $id = $block['id'] ?? null;
            $pregunta = self::enunciado($block);
            $clave = $props['correct'] ?? null;
            $vacia = $clave === null || $clave === '' || $clave === [];

            // 1. Puntos sin clave. En texto libre no es un fallo: se corrige a
            //    mano. En el resto, la pregunta no la acierta nadie nunca.
            if ($vacia) {
                if (! QuizGrader::esTextoLibre($kind)) {
                    $avisos[] = self::aviso('sin_clave', $id, $pregunta,
                        'Tiene puntos pero no has marcado cuál es la respuesta correcta: nadie va a acertarla.',
                        'alta');
                }

                continue;
            }

            // 2. La clave tiene que estar entre las opciones declaradas. Se
            //    rompe sola al renombrar una opcion despues de elegirla.
            if (in_array($kind, self::CON_OPCIONES, true)) {
                $opciones = array_map('strval', $props['options'] ?? []);
                $elegidas = is_array($clave) ? $clave : [$clave];

                foreach ($elegidas as $valor) {
                    if (! in_array((string) $valor, $opciones, true)) {
                        $avisos[] = self::aviso('clave_fuera_de_opciones', $id, $pregunta,
                            'La respuesta correcta («'.$valor.'») ya no está entre las opciones.',
                            'alta');
                        break;
                    }
                }
            }

            // 3. Rango: una clave de 10 en una escala de 1 a 5 no se alcanza.
            if (in_array($kind, self::NUMERICOS, true)) {
                $min = (float) ($props['min'] ?? 1);
                $max = $kind === 'q_stars'
                    ? (float) ($props['stars'] ?? 5)
                    : (float) ($props['max'] ?? 5);

                if (! is_numeric($clave)) {
                    $avisos[] = self::aviso('clave_no_numerica', $id, $pregunta,
                        'La respuesta correcta tiene que ser un número entre '.self::cifra($min).' y '.self::cifra($max).'.',
                        'alta');
                } elseif ((float) $clave < $min || (float) $clave > $max) {
                    $avisos[] = self::aviso('clave_fuera_de_rango', $id, $pregunta,
                        'La respuesta correcta ('.$clave.') queda fuera del rango '.self::cifra($min).'–'.self::cifra($max).'.',
                        'alta');
                }
            }

            // 4. Fecha: el formato que compara el navegador es aaaa-mm-dd.
            if ($kind === 'q_date' && ! preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $clave)) {
                $avisos[] = self::aviso('fecha_mal_formada', $id, $pregunta,
                    'La fecha correcta tiene que escribirse como aaaa-mm-dd.',
                    'alta');
            }

            // 5. Puntuada pero escondida tras una condicion: quien no cumpla la
            //    condicion no la ve y aun asi le cuenta en el maximo.
            if (! empty($props['condition']['blockId'])) {
                $avisos[] = self::aviso('puntuada_condicionada', $id, $pregunta,
                    'Solo se muestra si se cumple una condición, pero suma al total: quien no la vea parte con esos puntos perdidos.',
                    'media');
            }
        }

        // 6. Declarado como examen y sin nada que calificar.
        if ($declarado && $puntuadas === 0) {
            $avisos[] = self::aviso('examen_sin_preguntas', null, '',
                'Está marcada como examen pero ninguna pregunta tiene puntos: todo el mundo sacaría 0 de 0.',
                'alta');
        }

        // Las graves primero, conservando el orden de la hoja dentro de cada
        // grupo: el autor recorre la lista de arriba abajo.
        $orden = ['alta' => 0, 'media' => 1, 'baja' => 2];
        $indice = 0;

        $conIndice = array_map(function ($a) use (&$indice) {
            $a['_i'] = $indice++;

            return $a;
        }, $avisos);

        usort($conIndice, function ($a, $b) use ($orden) {
            return [$orden[$a['gravedad']], $a['_i']] <=> [$orden[$b['gravedad']], $b['_i']];
        });

        return array_map(function ($a) {
            unset($a['_i']);

            return $a;
        }, $conIndice);
    }

    /** Cuenta y puntos, para el chip de la barra del editor. */
    public static function resumen(array $blocks, ?array $settings = null): array
    {
        $puntuadas = 0;

        foreach ($blocks as $block) {
            if (! str_starts_with((string) ($block['kind'] ?? ''), 'q_')) {
                continue;
            }

            if ((float) ($block['props']['points'] ?? 0) > 0) {
                $puntuadas++;
            }
        }

        $avisos = self::revisar($blocks, $settings);

        return [
            'esExamen' => QuizGrader::isQuiz($settings, $blocks),
            'preguntas' => $puntuadas,
            'puntos' => QuizGrader::totalPoints($blocks),
            'avisos' => count($avisos),
        ];
    }

    private static function aviso(string $codigo, ?string $blockId, string $pregunta, string $mensaje, string $gravedad): array
    {
        return [
            'codigo' => $codigo,
            'blockId' => $blockId,
            'pregunta' => $pregunta,
            'mensaje' => $mensaje,
            'gravedad' => $gravedad,
        ];
    }

    private static function enunciado(array $block): string
    {
        $props = $block['props'] ?? [];
        $texto = trim(strip_tags((string) ($props['html'] ?? $props['label'] ?? '')));

        return $texto;
    }

    /** 5 y no 5.0: la escala se lee como la escribio el autor. */
    private static function cifra(float $n): string
    {
        return rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.');
    }
}
