<?php

namespace Tests\Unit;

use App\Support\QuizChecklist;
use PHPUnit\Framework\TestCase;

/**
 * La revision previa del examen, contra la fixture compartida.
 *
 * Mismo patron que styles.js/BlockStyles y conditions.js/ConditionEvaluator:
 * el archivo no lo genera ninguno de los dos lados, los dos lo afirman. Cuando
 * uno deriva falla solo su suite, y eso dice que mitad se movio.
 */
class QuizChecklistTest extends TestCase
{
    /** @return array<int, array> */
    private function casos(): array
    {
        $ruta = __DIR__.'/../fixtures/quiz-checklist.json';

        $this->assertFileExists($ruta);

        return json_decode(file_get_contents($ruta), true, 512, JSON_THROW_ON_ERROR);
    }

    public function test_the_checklist_matches_the_shared_fixture(): void
    {
        $casos = $this->casos();

        $this->assertGreaterThan(10, count($casos));

        foreach ($casos as $i => $caso) {
            $avisos = QuizChecklist::revisar($caso['blocks'], $caso['settings'] ?? null);

            // Se comparan las tres cosas que los dos lados tienen que producir
            // igual. El texto del mensaje se deja fuera a proposito: es copia
            // visible y cambiarlo no puede romper la paridad.
            $obtenido = array_map(fn ($a) => [
                'codigo' => $a['codigo'],
                'blockId' => $a['blockId'],
                'gravedad' => $a['gravedad'],
            ], $avisos);

            $this->assertSame(
                $caso['esperado'],
                $obtenido,
                "Caso {$i} ({$caso['_nota']}): QuizChecklist difiere de la fixture. ".
                'Si el cambio es a proposito, actualizar tests/fixtures/quiz-checklist.json '.
                'y revisar resources/js/builder/examen.js.'
            );
        }
    }

    /** Todo aviso lleva un mensaje escrito para quien lo va a leer. */
    public function test_every_warning_carries_a_message(): void
    {
        foreach ($this->casos() as $caso) {
            foreach (QuizChecklist::revisar($caso['blocks'], $caso['settings'] ?? null) as $aviso) {
                $this->assertNotSame('', trim($aviso['mensaje']));
                $this->assertStringNotContainsString('undefined', $aviso['mensaje']);

                // Escrito en espanol y de cara a quien lo lee, no un codigo
                $this->assertMatchesRegularExpression('/[a-záéíóúñ]{4,}/u', $aviso['mensaje']);
            }
        }
    }

    public function test_the_summary_counts_scored_questions_and_points(): void
    {
        $blocks = [
            ['id' => 'a', 'kind' => 'q_radio', 'props' => ['points' => 4, 'correct' => 'x', 'options' => ['x']]],
            ['id' => 'b', 'kind' => 'q_text', 'props' => ['points' => 6]],
            ['id' => 'c', 'kind' => 'q_text', 'props' => []],
            ['id' => 'd', 'kind' => 'text', 'props' => ['points' => 99]],
        ];

        $resumen = QuizChecklist::resumen($blocks, null);

        $this->assertSame(2, $resumen['preguntas']);
        $this->assertSame(10.0, $resumen['puntos']);
        $this->assertTrue($resumen['esExamen']);
        $this->assertSame(0, $resumen['avisos']);
    }
}
