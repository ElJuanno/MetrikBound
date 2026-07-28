<?php

namespace App\Support;

/**
 * Gemelo PHP de resources/js/builder/conditions.js.
 *
 * El navegador oculta y muestra bloques en vivo, pero eso es cosmetico: quien
 * decide si una pregunta cuenta como obligatoria es el servidor. Sin esta
 * clase, una pregunta obligatoria escondida por una condicion bloquearia el
 * envio para siempre.
 *
 * Los casos compartidos estan en tests/fixtures/conditions.json y los asserta
 * este lado y el de JS.
 */
class ConditionEvaluator
{
    public static function evaluate(?array $condicion, array $respuestas): bool
    {
        if (empty($condicion['blockId']) || empty($condicion['operator'])) {
            return true;
        }

        $valor = $respuestas[$condicion['blockId']] ?? null;
        $esperado = (string) ($condicion['value'] ?? '');

        return match ($condicion['operator']) {
            'answered' => ! self::vacio($valor),
            'empty' => self::vacio($valor),

            'equals' => ! self::vacio($valor) && in_array($esperado, self::lista($valor), true),

            // Sin responder todavia no contradice nada: se muestra
            'not_equals' => self::vacio($valor) || ! in_array($esperado, self::lista($valor), true),

            'contains' => ! self::vacio($valor) && self::contiene(self::lista($valor), $esperado),

            'greater' => ! self::vacio($valor) && (float) $valor > (float) $esperado,
            'less' => ! self::vacio($valor) && (float) $valor < (float) $esperado,

            // Un operador desconocido no debe esconder contenido
            default => true,
        };
    }

    /**
     * Bloques visibles con las respuestas dadas.
     *
     * @return array<int, array>
     */
    public static function visibles(array $blocks, array $respuestas): array
    {
        return array_values(array_filter(
            $blocks,
            fn ($b) => self::evaluate($b['props']['condition'] ?? null, $respuestas)
        ));
    }

    /**
     * Traduce las respuestas crudas (indexadas por posicion) a un mapa por
     * block id, que es contra lo que se escriben las condiciones.
     *
     * @return array<string, mixed>
     */
    public static function respuestasPorBlockId(array $blocks, array $answers): array
    {
        $mapa = [];

        foreach ($blocks as $index => $block) {
            if (! empty($block['id']) && array_key_exists($index, $answers)) {
                $mapa[$block['id']] = $answers[$index];
            }
        }

        return $mapa;
    }

    private static function vacio($valor): bool
    {
        if ($valor === null) {
            return true;
        }

        if (is_array($valor)) {
            return array_filter($valor, fn ($v) => $v !== null && $v !== '') === [];
        }

        return trim((string) $valor) === '';
    }

    /**
     * Casillas y matriz llegan como lista; se comparan por pertenencia.
     *
     * @return array<int, string>
     */
    private static function lista($valor): array
    {
        if (is_array($valor)) {
            return array_map('strval', $valor);
        }

        if (is_string($valor) && str_starts_with($valor, '[')) {
            $decodificado = json_decode($valor, true);

            if (is_array($decodificado)) {
                return array_map('strval', $decodificado);
            }
        }

        return [(string) $valor];
    }

    /**
     * @param  array<int, string>  $valores
     */
    private static function contiene(array $valores, string $esperado): bool
    {
        foreach ($valores as $v) {
            if (mb_stripos($v, $esperado) !== false) {
                return true;
            }
        }

        return false;
    }
}
