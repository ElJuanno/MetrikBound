<?php

namespace App\Support;

/**
 * El texto de cada pregunta, calculado una sola vez y igual en todas partes.
 *
 * Las plantillas ponen el enunciado en el number_heading y dejan la pregunta
 * con html vacio. Cada superficie lo resolvia por su cuenta con
 * html ?? label ?? 'Pregunta', y como "??" solo atrapa null, fallaron las
 * tres por separado: la vista publica enseñaba la palabra "Pregunta", el CSV
 * titulaba seis columnas igual, y la pagina de resultados llamaba "Pregunta"
 * a todas sus tarjetas. Se arreglaron las dos primeras a mano y la tercera
 * seguia rota: tres copias del mismo arreglo es exactamente como vuelve.
 *
 * Reglas, en orden:
 *   1. Texto propio de la pregunta, si tiene (vacio cuenta como que no).
 *   2. El ultimo encabezado numerado que la precede.
 *   3. "Pregunta N", con N contado entre PREGUNTAS y no por posicion de
 *      bloque: la cuarta pregunta de una hoja con cabecera, bajada y recuadro
 *      no es la "Pregunta 9".
 */
class Enunciado
{
    /**
     * @return array<int, string> indice del bloque => enunciado
     */
    public static function mapa(array $blocks): array
    {
        $salida = [];
        $ultimoEncabezado = '';
        $ordinal = 0;

        foreach ($blocks as $index => $block) {
            $kind = (string) ($block['kind'] ?? '');
            $props = $block['props'] ?? [];

            if ($kind === 'number_heading') {
                $ultimoEncabezado = self::limpio($props['html'] ?? '');

                continue;
            }

            if (! str_starts_with($kind, 'q_')) {
                continue;
            }

            $ordinal++;

            $propio = self::limpio($props['html'] ?? $props['label'] ?? '');

            $salida[$index] = $propio !== ''
                ? $propio
                : ($ultimoEncabezado !== '' ? $ultimoEncabezado : 'Pregunta '.$ordinal);

            // Un encabezado titula a la pregunta que tiene debajo, no a todas
            // las que vengan despues hasta el siguiente.
            $ultimoEncabezado = '';
        }

        return $salida;
    }

    public static function de(array $blocks, int $index): string
    {
        return self::mapa($blocks)[$index] ?? 'Pregunta';
    }

    private static function limpio($html): string
    {
        $texto = html_entity_decode(strip_tags((string) $html), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace('/\s+/u', ' ', $texto));
    }
}
