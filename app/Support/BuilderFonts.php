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
     * URL de Google Fonts.
     *
     * @param  array<int, string>|null  $keys  claves a incluir; null = todas.
     *
     * El editor necesita el catalogo completo porque el usuario puede elegir
     * cualquier fuente. La encuesta publicada no: pedir 19 familias para un
     * documento que usa una o dos es peso tirado en la conexion del
     * encuestado, asi que ahi se pasa solo lo que el documento usa.
     */
    public static function googleFontsUrl(?array $keys = null): string
    {
        $weights = implode(';', config('builder.font_weights', [400, 700]));

        $families = [];

        foreach (self::all() as $font) {
            if (empty($font['google'])) {
                continue;
            }

            if ($keys !== null && ! in_array($font['key'], $keys, true)) {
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
     * Claves de fuente que realmente aparecen en un builder_state.
     *
     * @return array<int, string>
     */
    public static function usedIn(?array $state): array
    {
        $keys = [];

        foreach ($state['blocks'] ?? [] as $block) {
            $font = $block['props']['font'] ?? null;

            if (is_string($font) && $font !== '') {
                $keys[$font] = true;
            }
        }

        return array_keys($keys);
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
