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
    /**
     * La fuente de la propia interfaz.
     *
     * tailwind.config.js declara Inter como fuente del producto, pero solo el
     * builder cargaba tipografias: el resto de la aplicacion llevaba desde el
     * principio dibujandose con la del sistema. El tracking negativo de los
     * titulos esta calibrado para Inter, asi que sin ella ni siquiera el
     * espaciado era el previsto.
     *
     * Sale del mismo catalogo que las del editor para no tener dos listas.
     */
    public static function interfazUrl(): string
    {
        $inter = collect(self::all())->firstWhere('key', 'inter');

        if (empty($inter['google'])) {
            return '';
        }

        // Se pide el eje variable (opsz) y no instancias sueltas: sin el,
        // font-optical-sizing no tiene nada que ajustar y el titulo grande se
        // dibuja con el mismo ojo que el texto de 12px.
        return 'https://fonts.googleapis.com/css2?family='
            .str_replace(' ', '+', $inter['google'])
            .':opsz,wght@14..32,400..700&display=swap';
    }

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
