<?php

namespace App\Support;

/**
 * Gemelo PHP de resources/js/builder/pages.js.
 *
 * Un bloque pertenece a una pagina por su props.page. Se eligio eso en vez de
 * reestructurar builder_state.blocks en un arbol: es aditivo y no toca nada de
 * lo que depende de la lista plana (respuestas por block_id, validacion, CSV
 * y condiciones).
 *
 * El envio sigue siendo uno solo: las paginas son agrupacion visual, asi que
 * no hay estado parcial que guardar ni respuestas a medias.
 */
class SurveyPages
{
    public static function pageOf(array $block): int
    {
        $n = $block['props']['page'] ?? 0;

        return (is_int($n) && $n >= 0) ? $n : 0;
    }

    /** Siempre al menos una. */
    public static function count(array $blocks): int
    {
        $max = 0;

        foreach ($blocks as $block) {
            $max = max($max, self::pageOf($block) + 1);
        }

        return max($max, 1);
    }

    /**
     * Agrupa en paginas consecutivas, salteando las vacias: una pagina sin
     * bloques le mostraria al encuestado un paso en blanco.
     *
     * Cada bloque conserva su originalIndex, que es lo que nombra los inputs.
     *
     * @return array<int, array<int, array>>
     */
    public static function group(array $nodes): array
    {
        $porPagina = [];

        foreach ($nodes as $node) {
            $porPagina[self::pageOf($node)][] = $node;
        }

        ksort($porPagina);

        return array_values($porPagina);
    }
}
