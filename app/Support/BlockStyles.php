<?php

namespace App\Support;

/**
 * Resolver de estilos de bloque para las vistas publicas.
 *
 * Gemelo PHP de resources/js/builder/styles.js. El editor renderiza en JS y la
 * encuesta publicada en Blade; sin un resolver por lado, cada propiedad de
 * estilo habria que repetirla en cada tipo de bloque de los dos renderizadores.
 *
 * Cualquier cambio aqui debe replicarse en resources/js/builder/styles.js.
 */
class BlockStyles
{
    private const SHADOWS = [
        'none' => 'none',
        'sm' => '0 1px 3px rgba(15,23,42,.12)',
        'md' => '0 6px 18px rgba(15,23,42,.14)',
        'lg' => '0 18px 40px rgba(15,23,42,.18)',
    ];

    /**
     * Fondo del bloque: color plano o degradado si props.gradient esta activo.
     */
    public static function background(array $props): string
    {
        $bg = $props['bg'] ?? '';

        if ($bg === '' || $bg === null) {
            return '';
        }

        if (! empty($props['gradient']) && ! empty($props['gradientTo'])) {
            $angle = self::num($props['gradientAngle'] ?? null, 135);

            return "linear-gradient({$angle}deg, {$bg}, {$props['gradientTo']})";
        }

        return (string) $bg;
    }

    /**
     * Declaraciones CSS comunes a cualquier bloque.
     *
     * @return array<string, string>
     */
    public static function box(array $props): array
    {
        $out = [];

        $radius = self::num($props['radius'] ?? null, 0);
        if ($radius > 0) {
            $out['border-radius'] = "{$radius}px";
        }

        if (isset($props['padding']) && $props['padding'] !== '') {
            $out['padding'] = self::num($props['padding'], 0).'px';
        }

        $shadow = self::SHADOWS[$props['shadow'] ?? ''] ?? null;
        if ($shadow !== null && $shadow !== 'none') {
            $out['box-shadow'] = $shadow;
        }

        $lineHeight = self::num($props['lineHeight'] ?? null, 0);
        if ($lineHeight > 0) {
            $out['line-height'] = (string) $lineHeight;
        }

        if (isset($props['letterSpacing']) && $props['letterSpacing'] !== '') {
            $out['letter-spacing'] = self::num($props['letterSpacing'], 0).'px';
        }

        if (! empty($props['bold'])) {
            $out['font-weight'] = '800';
        }

        if (! empty($props['italic'])) {
            $out['font-style'] = 'italic';
        }

        if (! empty($props['underline'])) {
            $out['text-decoration'] = 'underline';
        }

        $background = self::background($props);
        if ($background !== '') {
            $out['background'] = $background;
        }

        return $out;
    }

    /**
     * Cadena lista para un atributo style.
     */
    public static function boxString(array $props): string
    {
        $parts = [];

        foreach (self::box($props) as $property => $value) {
            $parts[] = "{$property}:{$value}";
        }

        return implode(';', $parts);
    }

    private static function num($value, float $fallback): float|int
    {
        if (! is_numeric($value)) {
            return $fallback;
        }

        $number = $value + 0;

        return is_float($number) && floor($number) == $number ? (int) $number : $number;
    }
}
