<?php

namespace Tests\Feature;

use App\Models\Answer;
use App\Models\Response;
use App\Models\Survey;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Corregir una entrega anterior a awarded_points no puede hundir su nota.
 *
 * Esas entregas guardan la nota solo en responses.score y NULL en cada
 * respuesta. La nota se recalcula como la suma de awarded_points, asi que
 * calificar a mano UNA respuesta dejaba la nota en lo recien escrito. En los
 * datos reales, un 12/12 pasaba a 0/12 al poner un cero en una sola pregunta.
 */
class CorreccionHeredadaTest extends TestCase
{
    use RefreshDatabase;

    private User $autor;

    private Survey $examen;

    protected function setUp(): void
    {
        parent::setUp();

        $this->autor = User::factory()->create();
        $this->examen = Survey::create([
            'user_id' => $this->autor->id,
            'title' => 'Geografía',
            'status' => 'published',
            'share_token' => (string) Str::uuid(),
            'builder_state' => ['v' => 2, 'page' => [], 'blocks' => [
                ['id' => 'cap', 'kind' => 'q_radio', 'props' => ['html' => '¿Capital?', 'options' => ['París', 'Roma'], 'points' => 3, 'correct' => 'París']],
                ['id' => 'pai', 'kind' => 'q_check', 'props' => ['html' => '¿Países?', 'options' => ['Portugal', 'Berlín', 'Marruecos'], 'points' => 4, 'correct' => ['Portugal', 'Marruecos']]],
                ['id' => 'con', 'kind' => 'q_numeric', 'props' => ['html' => '¿Continentes?', 'min' => 1, 'max' => 10, 'points' => 2, 'correct' => '5']],
                ['id' => 'rio', 'kind' => 'q_text', 'props' => ['html' => '¿Río?', 'points' => 3, 'correct' => 'Nilo']],
            ]],
        ]);
    }

    /** Una entrega como las de antes: nota guardada, respuestas sin puntos. */
    private function entregaHeredada(string $rio, float $nota): array
    {
        $r = Response::create([
            'survey_id' => $this->examen->id,
            'ip_hash' => hash('sha256', Str::random(6)),
            'completed_at' => now(),
            'score' => $nota,
            'max_score' => 12,
        ]);

        $filas = [];
        foreach ([['cap', 0, 'París'], ['pai', 1, json_encode(['Portugal', 'Marruecos'])], ['con', 2, '5'], ['rio', 3, $rio]] as [$id, $i, $v]) {
            $filas[$id] = Answer::create([
                'response_id' => $r->id, 'block_id' => $id, 'block_index' => $i,
                'value' => $v, 'awarded_points' => null,
            ]);
        }

        return [$r, $filas];
    }

    public function test_grading_one_answer_keeps_the_rest_of_the_score(): void
    {
        [$entrega, $filas] = $this->entregaHeredada('Nilo', 12);

        $this->actingAs($this->autor)
            ->put(route('results.grade', [$this->examen, $filas['rio']]), ['awarded_points' => 0])
            ->assertRedirect();

        // 3 + 4 + 2 de las que acerto, y 0 en la que se acaba de calificar
        $this->assertSame(9.0, (float) $entrega->fresh()->score);
    }

    /** «Dar por buena» una variante que no coincidio suma, no reemplaza. */
    public function test_accepting_a_variant_adds_its_points(): void
    {
        [$entrega, $filas] = $this->entregaHeredada('el Nilo', 9);

        $this->actingAs($this->autor)
            ->put(route('results.grade', [$this->examen, $filas['rio']]), ['awarded_points' => 3])
            ->assertRedirect();

        $this->assertSame(12.0, (float) $entrega->fresh()->score);
    }

    /** Las demas respuestas quedan con sus puntos: la suma vuelve a ser la nota. */
    public function test_the_other_answers_get_their_points_written(): void
    {
        [$entrega, $filas] = $this->entregaHeredada('Nilo', 12);

        $this->actingAs($this->autor)
            ->put(route('results.grade', [$this->examen, $filas['rio']]), ['awarded_points' => 3]);

        $this->assertSame(3.0, (float) $filas['cap']->fresh()->awarded_points);
        $this->assertSame(4.0, (float) $filas['pai']->fresh()->awarded_points);
        $this->assertSame(2.0, (float) $filas['con']->fresh()->awarded_points);
        $this->assertSame(12.0, (float) $entrega->fresh()->score);
    }

    /**
     * Si la clave cambio despues de entregar, los puntos de cada respuesta ya
     * no se pueden recuperar. Entonces la nota congelada no se toca: mejor una
     * nota que no refleja el ultimo cambio que una nota inventada.
     */
    public function test_a_score_that_cannot_be_rebuilt_is_left_alone(): void
    {
        // Guardada con 10, pero la clave actual solo le daria 12
        [$entrega, $filas] = $this->entregaHeredada('Nilo', 10);

        $this->actingAs($this->autor)
            ->put(route('results.grade', [$this->examen, $filas['rio']]), ['awarded_points' => 0]);

        $this->assertSame(10.0, (float) $entrega->fresh()->score);
        $this->assertNull($filas['cap']->fresh()->awarded_points);
    }
}
