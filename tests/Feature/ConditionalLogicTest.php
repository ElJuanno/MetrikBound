<?php

namespace Tests\Feature;

use App\Models\Survey;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Lo que importa del lado del servidor no es esconder el bloque —eso lo hace
 * el navegador— sino que una pregunta escondida no exija respuesta ni guarde
 * la que llegue.
 */
class ConditionalLogicTest extends TestCase
{
    use RefreshDatabase;

    private function survey(): Survey
    {
        return Survey::create([
            'user_id' => User::factory()->create()->id,
            'title' => 'Con condiciones',
            'status' => 'published',
            'response_mode' => 'anonymous',
            'allow_multiple_responses' => true,
            'is_public' => true,
            'visibility' => 'public',
            'builder_state' => ['v' => 2, 'page' => null, 'blocks' => [
                ['id' => 'raiz', 'kind' => 'q_yesno', 'x' => 0, 'y' => 0, 'w' => 300,
                    'props' => ['html' => '¿Compraste algo?', 'required' => true]],
                ['id' => 'rama', 'kind' => 'q_text', 'x' => 0, 'y' => 80, 'w' => 300,
                    'props' => ['html' => '¿Qué compraste?', 'required' => true,
                        'condition' => ['blockId' => 'raiz', 'operator' => 'equals', 'value' => 'Sí']]],
            ]],
        ]);
    }

    private function submit(Survey $s, array $answers)
    {
        return $this->post(route('surveys.public.submit', $s->share_token), ['answers' => $answers]);
    }

    public function test_a_hidden_required_question_does_not_block_the_submission(): void
    {
        $survey = $this->survey();

        // 'rama' es obligatoria pero su condicion no se cumple
        $this->submit($survey, [0 => 'No'])
            ->assertSessionHasNoErrors()
            ->assertRedirect();
    }

    public function test_a_visible_required_question_is_still_enforced(): void
    {
        $survey = $this->survey();

        $this->submit($survey, [0 => 'Sí'])->assertSessionHasErrors('answers.1');

        $this->submit($survey, [0 => 'Sí', 1 => 'Un teclado'])->assertSessionHasNoErrors();
    }

    public function test_answers_to_hidden_questions_are_not_stored(): void
    {
        $survey = $this->survey();

        // Alguien manda la rama aunque su condicion no se cumpla
        $this->submit($survey, [0 => 'No', 1 => 'colado'])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('answers', ['block_id' => 'raiz', 'value' => 'No']);
        $this->assertDatabaseMissing('answers', ['block_id' => 'rama']);
    }
}
