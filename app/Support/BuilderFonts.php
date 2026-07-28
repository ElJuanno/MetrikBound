<?php

namespace App\Support;

/**
 * Acceso al catalogo de fuentes definido en config/builder.php.
 *
 * Existe para que el editor y la encuesta publicada carguen exactamente las
 * mismas familias: si una vista carga menos fuentes que el selector del
 * builder, el usuario elige una fuente que nunca se llega a ver.
 */
class BuilderFonts
{
    /**
     * @return array<int, array{key: string, name: string, google: ?string, css: string}>
     */
    public static function all(): array
    {
        return config('builder.fonts', []);
    }

    /**
     * Stack CSS de una fuente. Cae en la primera del catalogo si la clave no
     * existe (encuestas viejas guardadas con una fuente que ya se quito).
     */
    public static function cssStack(?string $key): string
    {
        $fonts = self::all();

        if ($fonts === []) {
            return 'Inter, ui-sans-serif, system-ui';
        }

        foreach ($fonts as $font) {
            if ($font['key'] === $key) {
                return $font['css'];
            }
        }

        return $fonts[0]['css'];
    }

    /**
     * URL de Google Fonts con todas las familias del catalogo.
     */
    public static function googleFontsUrl(): string
    {
        $weights = implode(';', config('builder.font_weights', [400, 700]));

        $families = [];

        foreach (self::all() as $font) {
            if (empty($font['google'])) {
                continue;
            }

            $families[] = 'family='.str_replace(' ', '+', $font['google']).':wght@'.$weights;
        }

        if ($families === []) {
            return '';
        }

        return 'https://fonts.googleapis.com/css2?'.implode('&', $families).'&display=swap';
    }

    /**
     * Catalogo en el formato que espera resources/js/builder/config.js.
     *
     * @return array<int, array{k: string, n: string, css: string}>
     */
    public static function forJavascript(): array
    {
        return array_map(fn (array $font) => [
            'k' => $font['key'],
            'n' => $font['name'],
            'css' => $font['css'],
        ], self::all());
    }
}
