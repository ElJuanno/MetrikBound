<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * El sistema visual, verificado en vez de documentado.
 *
 * Dos cosas se rompieron solas antes de existir este archivo: el gris de las
 * etiquetas no llegaba al minimo de contraste en ninguna superficie, y las
 * clases del sistema (.card, .badge-*) estaban declaradas pero no las usaba
 * nadie: 26 copias del mismo markup a mano, cada una un poco distinta.
 */
class DesignSystemTest extends TestCase
{
    /**
     * Superficies claras sobre las que puede caer texto.
     *
     * Son las tres del bloque :root de app.css. Si cambian alli y no aqui, la
     * aritmetica de este archivo comprueba contra unas superficies que ya no
     * existen y deja de proteger nada — por eso test_the_surfaces_match_the_css
     * las compara contra el CSS de verdad.
     */
    private const SUPERFICIES = [
        'blanco' => '#ffffff',
        'muted' => '#f2f8fa',
        'sunken' => '#ebf3f4',
    ];

    private const VISTAS = __DIR__.'/../../resources/views';

    /** Luminancia relativa segun WCAG 2.1. */
    private function luminancia(string $hex): float
    {
        $hex = ltrim($hex, '#');
        $canales = array_map(function ($c) {
            $v = hexdec($c) / 255;

            return $v <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
        }, str_split($hex, 2));

        return 0.2126 * $canales[0] + 0.7152 * $canales[1] + 0.0722 * $canales[2];
    }

    private function contraste(string $a, string $b): float
    {
        $la = $this->luminancia($a);
        $lb = $this->luminancia($b);

        return round((max($la, $lb) + 0.05) / (min($la, $lb) + 0.05), 2);
    }

    /** Los hex de una escala declarada en tailwind.config.js. */
    private function escala(string $nombre): array
    {
        $config = file_get_contents(__DIR__.'/../../tailwind.config.js');

        preg_match('/const '.$nombre.' = \{(.+?)\};/s', $config, $m);
        $this->assertNotEmpty($m, "No se encontro la escala '$nombre' en tailwind.config.js");

        preg_match_all("/(\d+):\s*'(#[0-9a-fA-F]{6})'/", $m[1], $pares, PREG_SET_ORDER);

        return array_column($pares, 2, 1);
    }

    /** Los blades de la aplicacion. El builder y la vista publica pintan
     *  contenido del usuario, no interfaz nuestra: quedan fuera. */
    private function blades(): array
    {
        $todos = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::VISTAS));
        $salida = [];

        foreach ($todos as $f) {
            $ruta = str_replace('\\', '/', $f->getPathname());

            if (str_ends_with($ruta, '.blade.php')
                && ! str_contains($ruta, '/builder/')
                && ! str_contains($ruta, '/surveys/public/')) {
                $salida[$ruta] = file_get_contents($ruta);
            }
        }

        return $salida;
    }

    /**
     * El gris de etiquetas tiene que servir sobre las tres superficies.
     *
     * slate-500 valia #767e88 y daba 3.63 sobre la superficie hundida, con
     * 4.5 de minimo. Es el color de cada rotulo del producto, asi que fallaba
     * en todas las pantallas a la vez.
     */
    /**
     * Las superficies de arriba tienen que ser las del CSS.
     *
     * Toda la aritmetica de contraste de este archivo se hace contra esas tres
     * constantes. Si alguien cambia --surface-muted en app.css y no aqui, los
     * demas tests siguen pasando midiendo contra un fondo que ya no se pinta:
     * el guardia se queda verde y deja de proteger.
     */
    public function test_the_surfaces_match_the_css(): void
    {
        $css = file_get_contents(__DIR__.'/../../resources/css/app.css');

        $tokens = [
            'blanco' => '--surface',
            'muted' => '--surface-muted',
            'sunken' => '--surface-sunken',
        ];

        foreach ($tokens as $nombre => $token) {
            preg_match('/'.preg_quote($token, '/').':\s*(#[0-9a-fA-F]{6})\s*;/', $css, $m);

            $this->assertNotEmpty($m, "app.css no declara {$token}");

            $this->assertSame(
                strtolower(self::SUPERFICIES[$nombre]),
                strtolower($m[1]),
                "La superficie «{$nombre}» de este test ({$token}) no coincide con app.css. ".
                'Actualiza SUPERFICIES o el contraste se mide contra un fondo que no se pinta.'
            );
        }
    }

    public function test_the_label_grey_passes_aa_on_every_surface(): void
    {
        $slate500 = $this->escala('neutral')[500];

        foreach (self::SUPERFICIES as $nombre => $fondo) {
            $this->assertGreaterThanOrEqual(
                4.5,
                $this->contraste($slate500, $fondo),
                "slate-500 ($slate500) no llega a 4.5:1 sobre $nombre ($fondo)"
            );
        }
    }

    /** Los grises de texto corrido tienen que pasar; los claros son para
     *  bordes y separadores, no para leer. */
    public function test_every_text_grey_passes_aa_on_white(): void
    {
        $neutral = $this->escala('neutral');

        foreach ([500, 600, 700, 800, 900, 950] as $paso) {
            $this->assertGreaterThanOrEqual(
                4.5,
                $this->contraste($neutral[$paso], '#ffffff'),
                "slate-$paso ({$neutral[$paso]}) no sirve para texto sobre blanco"
            );
        }
    }

    /** El acento se usa para foco y para texto sobre su propio fondo suave. */
    public function test_the_accent_works_as_text_on_its_soft_background(): void
    {
        $accent = $this->escala('accent');

        $this->assertGreaterThanOrEqual(
            4.5,
            $this->contraste($accent[700], $accent[50]),
            'accent-700 sobre accent-50 es la combinacion de .badge-primary'
        );
    }

    /**
     * Ninguna vista puede pisar el fondo del body con un valor arbitrario.
     *
     * Cuatro layouts traian bg-[#f6f8fb] encima de --surface-muted (#f7f8f9):
     * dos grises casi iguales, y el token no lo usaba nadie.
     */
    public function test_no_view_overrides_the_surface_token(): void
    {
        foreach ($this->blades() as $ruta => $contenido) {
            $this->assertDoesNotMatchRegularExpression(
                '/<body[^>]*\bbg-\[#/',
                $contenido,
                basename($ruta).' fija el fondo del body a mano en vez de usar --surface-muted'
            );
        }
    }

    /**
     * Las clases del sistema existen para usarse.
     *
     * Cada patron de aca tiene su clase en app.css. Repetir el markup a mano
     * es como aparecieron tres insignias de estado distintas para el mismo
     * dato y un boton sin hover al lado de dos que si lo tenian.
     */
    public function test_views_use_the_system_classes_instead_of_copying_them(): void
    {
        $prohibidos = [
            'rounded-lg border border-slate-200 bg-white' => '.card / .card-flush',
            'rounded-xl border border-slate-100 bg-white' => '.card / .card-flush',
            'uppercase tracking-[0.16em]' => '.label-eyebrow',
            'text-xs font-medium uppercase tracking-[.1em]' => '.label-eyebrow',
        ];

        foreach ($this->blades() as $ruta => $contenido) {
            foreach ($prohibidos as $patron => $clase) {
                $this->assertStringNotContainsString(
                    $patron,
                    $contenido,
                    basename($ruta)." repite a mano lo que ya es $clase"
                );
            }
        }
    }

    /** Un solo peso para titulos y rotulos: el sistema es semibold. */
    public function test_no_view_uses_font_bold(): void
    {
        foreach ($this->blades() as $ruta => $contenido) {
            $this->assertStringNotContainsString(
                'font-bold',
                $contenido,
                basename($ruta).' usa font-bold; el sistema usa font-semibold'
            );
        }
    }

    /** Toda clase que las vistas invoquen tiene que estar declarada. */
    public function test_the_system_classes_used_by_views_all_exist(): void
    {
        $css = file_get_contents(__DIR__.'/../../resources/css/app.css');
        $usadas = [];

        foreach ($this->blades() as $contenido) {
            // El token entero, no su prefijo: con \bcard\b una clase mal
            // escrita como "card-fantasma" pasaba, porque adentro hay un
            // "card" que si existe.
            // Los prefijos que exigen sufijo lo exigen de verdad: si no, la
            // etiqueta <label> del HTML entraba como si fuera clase nuestra.
            preg_match_all(
                '/\b(card(?:-[a-z]+)?|badge(?:-[a-z]+)?|btn-[a-z]+|label-[a-z]+|page-[a-z]+|nav-link(?:-[a-z]+)?)\b/',
                $contenido,
                $m
            );
            $usadas = array_merge($usadas, $m[1]);
        }

        foreach (array_unique($usadas) as $clase) {
            $this->assertStringContainsString(
                '.'.$clase.' {',
                $css,
                "Las vistas usan .$clase pero no esta declarada en app.css"
            );
        }
    }
}
