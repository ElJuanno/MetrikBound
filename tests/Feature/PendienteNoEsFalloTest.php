<?php

namespace Tests\Feature;

use App\Support\QuizGrader;
use PHPUnit\Framework\TestCase;

/**
 * Texto libre que no coincide con la clave queda pendiente, no fallado.
 *
 * «el Nilo» y «río Nilo» son correctas y la comparacion exacta no las acierta.
 * Antes solo el texto libre SIN clave se marcaba pendiente, asi que quien
 * escribia «el Nilo» recibia un ✕ y 0/3 sin saber que la nota podia subir.
 */
class PendienteNoEsFalloTest extends TestCase
{
    private const BLOQUES = [
        8 => ['id' => 'rio', 'kind' => 'q_text', 'props' => ['html' => '¿Río?', 'points' => 3, 'correct' => 'Nilo']],
    ];

    private function detalle($valor): array
    {
        return QuizGrader::grade(self::BLOQUES, [8 => $valor])['detalle'][8];
    }

    public function test_a_variant_is_pending_not_wrong(): void
    {
        foreach (['el Nilo', 'río Nilo'] as $v) {
            $d = $this->detalle($v);
            $this->assertFalse($d['correcta']);
            $this->assertTrue($d['pendiente'], "«{$v}» deberia quedar pendiente");
        }
    }

    public function test_a_match_is_simply_right(): void
    {
        foreach (['Nilo', 'NILO', 'nilo'] as $v) {
            $d = $this->detalle($v);
            $this->assertTrue($d['correcta']);
            $this->assertFalse($d['pendiente']);
        }
    }

    /** Vacio no es pendiente: no hay nada que una persona pueda revisar. */
    public function test_an_empty_answer_is_just_wrong(): void
    {
        $d = $this->detalle('');
        $this->assertFalse($d['correcta']);
        $this->assertFalse($d['pendiente']);
    }

    /** Los tipos cerrados no cambian: un radio mal es un fallo. */
    public function test_closed_questions_are_never_pending(): void
    {
        $n = QuizGrader::grade([0 => ['id' => 'c', 'kind' => 'q_radio', 'props' => ['points' => 3, 'correct' => 'París', 'options' => ['París', 'Roma']]]], [0 => 'Roma']);
        $this->assertFalse($n['detalle'][0]['pendiente']);
    }
}
