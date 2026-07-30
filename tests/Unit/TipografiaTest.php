<?php

namespace Tests\Unit;

use App\Support\BuilderFonts;
use Tests\TestCase;

/**
 * La fuente que el producto dice usar tiene que servirse de verdad.
 *
 * tailwind.config.js declaraba Inter como fuente del producto desde el
 * principio, pero solo el builder cargaba tipografias: el resto de la
 * aplicacion llevaba todo el tiempo dibujandose con la del sistema. No se
 * nota como un error, se nota como que el producto esta menos cuidado, y el
 * tracking negativo de los titulos estaba calibrado para una fuente que no
 * llegaba a cargarse.
 */
class TipografiaTest extends TestCase
{
    // Hereda de Tests\TestCase y no del TestCase pelado porque interfazUrl()
    // lee el catalogo de config(), y eso necesita el contenedor levantado.

    private const VISTAS = __DIR__.'/../../resources/views';

    /** Vistas con <head> propio: cada una tiene que traer la fuente. */
    private function vistasConCabecera(): array
    {
        $iterador = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::VISTAS));
        $salida = [];

        foreach ($iterador as $archivo) {
            $ruta = $archivo->getPathname();

            if (! str_ends_with($ruta, '.blade.php')) {
                continue;
            }

            $contenido = file_get_contents($ruta);

            if (str_contains($contenido, '<head>')) {
                $salida[basename($ruta)] = $contenido;
            }
        }

        return $salida;
    }

    public function test_every_page_serves_the_interface_font(): void
    {
        $sinFuente = [];

        foreach ($this->vistasConCabecera() as $vista => $contenido) {
            // El builder trae el catalogo entero, que ya incluye Inter
            $carga = str_contains($contenido, 'interfazUrl')
                || str_contains($contenido, 'googleFontsUrl()');

            if (! $carga) {
                $sinFuente[] = $vista;
            }
        }

        $this->assertSame(
            [],
            $sinFuente,
            "Estas paginas declaran Inter y no la cargan:\n  ".implode("\n  ", $sinFuente)
        );
    }

    /** Inter tiene que ir primera, o la del sistema gana siempre. */
    public function test_inter_comes_first_in_every_stack(): void
    {
        $malOrdenadas = [];

        foreach ($this->vistasConCabecera() as $vista => $contenido) {
            preg_match_all('/font-family:\s*([^;]+);/', $contenido, $m);

            foreach ($m[1] as $pila) {
                $pila = trim($pila);

                if (! str_contains($pila, 'Inter') || str_contains($pila, 'inherit')) {
                    continue;
                }

                $primera = trim(explode(',', $pila)[0], " '\"");

                if ($primera !== 'Inter') {
                    $malOrdenadas[] = "$vista: Inter va detras de '$primera'";
                }
            }
        }

        $this->assertSame([], $malOrdenadas, "\n".implode("\n", $malOrdenadas));
    }

    /** Se pide el eje variable, no instancias sueltas. */
    public function test_the_variable_axis_is_requested(): void
    {
        $url = BuilderFonts::interfazUrl();

        $this->assertStringContainsString('family=Inter', $url);
        $this->assertStringContainsString(
            'opsz',
            $url,
            'Sin el eje opsz, font-optical-sizing no tiene nada que ajustar'
        );
        $this->assertStringContainsString('display=swap', $url);
    }
}
