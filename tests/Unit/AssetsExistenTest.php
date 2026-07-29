<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Toda imagen que una vista pide tiene que existir.
 *
 * El favicon apuntaba a images/Logo.png, que no estaba en el repositorio:
 * cada pagina de la aplicacion pedia un archivo que devolvia 404, y como un
 * favicon roto no rompe nada visible, llevaba asi desde el principio. Lo
 * mismo pasaba con images/logo.png en las pantallas de acceso, en la de
 * encuesta cerrada y en el boton del builder que inserta el logo en el
 * lienzo.
 */
class AssetsExistenTest extends TestCase
{
    private const VISTAS = __DIR__.'/../../resources/views';

    private const PUBLICO = __DIR__.'/../../public';

    /** @return array<string, string> ruta pedida => vista que la pide */
    private function imagenesReferenciadas(): array
    {
        $iterador = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::VISTAS));
        $referencias = [];

        foreach ($iterador as $archivo) {
            if (! str_ends_with($archivo->getPathname(), '.blade.php')) {
                continue;
            }

            $contenido = file_get_contents($archivo->getPathname());

            // asset('images/...') en cualquiera de sus formas
            preg_match_all("/asset\(\s*'([^']+\.(?:png|jpg|jpeg|svg|webp|ico|gif))'\s*\)/i", $contenido, $m);

            foreach ($m[1] as $ruta) {
                $referencias[$ruta] = basename($archivo->getPathname());
            }
        }

        return $referencias;
    }

    public function test_every_referenced_image_is_actually_there(): void
    {
        $faltantes = [];

        foreach ($this->imagenesReferenciadas() as $ruta => $vista) {
            if (! file_exists(self::PUBLICO.'/'.$ruta)) {
                $faltantes[] = "$ruta (lo pide $vista)";
            }
        }

        $this->assertSame(
            [],
            $faltantes,
            "Vistas que piden archivos que no existen:\n  ".implode("\n  ", $faltantes)
        );
    }

    /** Las dos piezas de marca, con el contenido que se espera. */
    public function test_the_brand_files_are_in_place(): void
    {
        foreach (['images/logo-metrikbound.svg', 'images/logo-metrikbound-nombre.svg'] as $ruta) {
            $completa = self::PUBLICO.'/'.$ruta;

            $this->assertFileExists($completa);

            $svg = file_get_contents($completa);
            $this->assertStringContainsString('<svg', $svg, "$ruta no parece un SVG");
            $this->assertStringContainsString('#2f6feb', $svg, "$ruta no usa el acento del producto");
        }
    }

    /** Ninguna vista puede seguir pidiendo los logos viejos. */
    public function test_no_view_still_asks_for_the_old_logos(): void
    {
        foreach ($this->imagenesReferenciadas() as $ruta => $vista) {
            $this->assertStringNotContainsStringIgnoringCase(
                'logos.png',
                $ruta,
                "$vista sigue usando el logo anterior"
            );
        }
    }

    /**
     * El favicon se declara en toda pagina que abre <head> propio.
     *
     * Las que extienden un layout lo heredan; las sueltas (portada, encuesta
     * publica, encuesta cerrada) tienen que traerlo ellas.
     */
    public function test_standalone_pages_declare_the_favicon(): void
    {
        $sueltas = [
            'welcome.blade.php',
            'surveys/public/closed.blade.php',
            'layouts/app.blade.php',
            'layouts/builder.blade.php',
        ];

        foreach ($sueltas as $vista) {
            $contenido = file_get_contents(self::VISTAS.'/'.$vista);

            $this->assertStringContainsString(
                'rel="icon"',
                $contenido,
                "$vista no declara favicon"
            );

            $this->assertStringContainsString(
                'logo-metrikbound.svg',
                $contenido,
                "$vista no usa el favicon nuevo"
            );
        }
    }
}
