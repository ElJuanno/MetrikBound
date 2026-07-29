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

    /**
     * Los PNG generados tienen que ser PNG validos y del tamano que dicen.
     *
     * Se generan con tools/generar-favicons.py. Antes se copiaban a mano
     * desde el navegador en base64 y un caracter de mas dejaba el chunk IDAT
     * con el CRC roto: el archivo pesaba lo esperado y no se veia.
     */
    public function test_the_generated_pngs_are_valid(): void
    {
        $esperados = [
            'images/favicon-16.png' => 16,
            'images/favicon-32.png' => 32,
            'images/apple-touch-icon.png' => 180,
        ];

        foreach ($esperados as $ruta => $lado) {
            $completa = self::PUBLICO.'/'.$ruta;
            $this->assertFileExists($completa);

            $datos = file_get_contents($completa);

            // Firma PNG: 89 50 4E 47 0D 0A 1A 0A
            $this->assertSame(
                '89504e470d0a1a0a',
                bin2hex(substr($datos, 0, 8)),
                "$ruta no tiene firma PNG"
            );

            [, $ancho, $alto] = unpack('N2', substr($datos, 16, 8)) + [1 => 0, 2 => 0];
            $this->assertSame($lado, $ancho, "$ruta no mide $lado de ancho");
            $this->assertSame($lado, $alto, "$ruta no mide $lado de alto");

            // Recorrer los chunks y comprobar cada CRC
            $i = 8;
            $tiene_iend = false;

            while ($i < strlen($datos)) {
                $largo = unpack('N', substr($datos, $i, 4))[1];
                $tipo = substr($datos, $i + 4, 4);
                $cuerpo = substr($datos, $i + 8, $largo);
                $crc = unpack('N', substr($datos, $i + 8 + $largo, 4))[1];

                $this->assertSame(
                    crc32($tipo.$cuerpo),
                    $crc,
                    "$ruta: el chunk $tipo tiene el CRC roto"
                );

                $tiene_iend = $tiene_iend || $tipo === 'IEND';
                $i += 12 + $largo;
            }

            $this->assertTrue($tiene_iend, "$ruta esta truncado: no llega al IEND");
        }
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

            // iOS ignora el SVG en apple-touch-icon: ahi hace falta un PNG
            $this->assertStringContainsString(
                'apple-touch-icon.png',
                $contenido,
                "$vista no ofrece icono PNG para iOS"
            );

            $this->assertStringContainsString(
                'favicon-32.png',
                $contenido,
                "$vista no ofrece el respaldo PNG de 32px"
            );
        }
    }
}
