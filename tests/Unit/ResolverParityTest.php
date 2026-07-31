<?php

namespace Tests\Unit;

use App\Support\BlockStyles;
use App\Support\ConditionEvaluator;
use App\Support\PageStyles;
use PHPUnit\Framework\TestCase;

/**
 * Gemelo de resources/js/builder/__tests__/parity.test.js.
 *
 * Los dos leen los mismos archivos de tests/fixtures y ninguno genera el
 * valor esperado: los dos lo comparan contra el archivo. Si un resolver
 * cambia de comportamiento, falla su test y el otro sigue verde, lo que
 * senala cual de los dos derivo.
 *
 * Cambiar a proposito el comportamiento de ambos = actualizar la fixture,
 * que es justo el momento en que conviene mirar los dos lados.
 */
class ResolverParityTest extends TestCase
{
    private function fixture(string $nombre): array
    {
        $ruta = dirname(__DIR__).'/fixtures/'.$nombre;

        $this->assertFileExists($ruta, "Falta la fixture compartida {$nombre}.");

        return json_decode(file_get_contents($ruta), true, 512, JSON_THROW_ON_ERROR);
    }

    public function test_block_styles_match_the_shared_fixture(): void
    {
        $casos = $this->fixture('block-styles.json');

        $this->assertGreaterThan(10, count($casos));

        foreach ($casos as $i => $caso) {
            $this->assertSame(
                $caso['esperado'],
                BlockStyles::boxString($caso['props'], $caso['kind'] ?? null),
                "Caso {$i}: BlockStyles difiere de la fixture. Si el cambio es a "
                .'proposito, actualizar tests/fixtures/block-styles.json y revisar '
                .'resources/js/builder/styles.js.'
            );
        }
    }

    public function test_conditions_match_the_shared_fixture(): void
    {
        $casos = $this->fixture('conditions.json');

        $this->assertGreaterThan(15, count($casos));

        foreach ($casos as $caso) {
            $this->assertSame(
                $caso['visible'],
                ConditionEvaluator::evaluate($caso['condicion'], $caso['respuestas']),
                "Caso «{$caso['caso']}»: ConditionEvaluator difiere de la fixture. "
                .'Si el cambio es a proposito, actualizar tests/fixtures/conditions.json '
                .'y revisar resources/js/builder/conditions.js.'
            );
        }
    }

    public function test_page_styles_match_the_shared_fixture(): void
    {
        $casos = $this->fixture('page-styles.json');

        foreach ($casos as $i => $caso) {
            $tamano = PageStyles::size($caso['page']);

            $this->assertSame(
                $caso['tamano'],
                $tamano['w'].'x'.$tamano['h'],
                "Caso {$i}: PageStyles::size difiere de la fixture."
            );

            $this->assertSame(
                $caso['fondo'],
                PageStyles::background($caso['page']),
                "Caso {$i}: PageStyles::background difiere de la fixture."
            );
        }
    }
}
