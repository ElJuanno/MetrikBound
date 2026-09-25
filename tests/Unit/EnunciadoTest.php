<?php

namespace Tests\Unit;

use App\Support\Enunciado;
use PHPUnit\Framework\TestCase;

/**
 * Una sola regla para el texto de cada pregunta. Tres superficies la
 * reimplementaron por separado y fallaron las tres del mismo modo.
 */
class EnunciadoTest extends TestCase
{
    private const HOJA = [
        ['kind' => 'header_band', 'props' => ['html' => 'Satisfacción']],
        ['kind' => 'text', 'props' => ['html' => 'Bajada']],
        ['kind' => 'number_heading', 'props' => ['html' => '¿Cómo calificarías la atención?']],
        ['kind' => 'q_radio', 'props' => ['html' => '']],
        ['kind' => 'number_heading', 'props' => ['html' => '<b>¿Volverías?</b>']],
        ['kind' => 'q_yesno', 'props' => ['html' => null]],
        ['kind' => 'q_text', 'props' => ['html' => '¿Tu nombre?']],
        ['kind' => 'q_stars', 'props' => []],
    ];

    public function test_a_template_question_takes_its_heading(): void
    {
        $m = Enunciado::mapa(self::HOJA);

        $this->assertSame('¿Cómo calificarías la atención?', $m[3]);
        $this->assertSame('¿Volverías?', $m[5], 'El formato del encabezado no puede colarse en el texto');
    }

    public function test_its_own_text_wins(): void
    {
        $this->assertSame('¿Tu nombre?', Enunciado::mapa(self::HOJA)[6]);
    }

    /** Un encabezado no titula a todas las preguntas que vengan despues. */
    public function test_a_heading_is_used_once(): void
    {
        $this->assertSame('Pregunta 4', Enunciado::mapa(self::HOJA)[7]);
    }

    /** La numeracion cuenta preguntas, no bloques: es la cuarta, no la octava. */
    public function test_the_fallback_counts_questions_not_blocks(): void
    {
        $this->assertStringEndsWith(' 4', Enunciado::mapa(self::HOJA)[7]);
    }

    public function test_only_questions_are_in_the_map(): void
    {
        $this->assertSame([3, 5, 6, 7], array_keys(Enunciado::mapa(self::HOJA)));
    }

    public function test_the_bare_word_never_comes_out_for_a_real_question(): void
    {
        foreach (Enunciado::mapa(self::HOJA) as $texto) {
            $this->assertNotSame('Pregunta', $texto);
        }
    }
}
