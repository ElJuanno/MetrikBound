<?php

namespace Tests\Feature;

use App\Models\Response;
use App\Models\Survey;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Los casos de aca son los que comprobe que el servidor aceptaba antes de
 * existir AnswerValidator: correo invalido, numero fuera de la escala, opcion
 * inexistente y envio vacio con preguntas obligatorias.
 */
class AnswerValidationTest extends TestCase
{
    use RefreshDatabase;

    private function surveyWith(array $blocks): Survey
    {
        return Survey::create([
            'user_id' => User::factory()->create()->id,
            'title' => 'Encuesta validada',
            'status' => 'published',
            'response_mode' => 'anonymous',
            'allow_multiple_responses' => true,
            'is_public' => true,
            'visibility' => 'public',
            'builder_state' => ['v' => 2, 'page' => null, 'blocks' => $blocks],
        ]);
    }

    private function question(string $kind, array $props = [], int $i = 0): array
    {
        return [
            'id' => 'q'.$i, 'kind' => $kind, 'x' => 0, 'y' => $i * 80, 'w' => 300,
            'props' => array_merge(['html' => 'Pregunta '.$i], $props),
        ];
    }

    private function submit(Survey $survey, array $answers)
    {
        return $this->post(route('surveys.public.submit', $survey->share_token), ['answers' => $answers]);
    }

    public function test_a_required_question_cannot_be_left_empty(): void
    {
        $survey = $this->surveyWith([$this->question('q_text', ['required' => true])]);

        $this->submit($survey, [])->assertSessionHasErrors('answers.0');

        $this->assertDatabaseCount('responses', 0);
    }

    public function test_an_optional_question_may_be_left_empty(): void
    {
        $survey = $this->surveyWith([$this->question('q_text', ['required' => false])]);

        $this->submit($survey, [])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame(1, Response::count());
    }

    public function test_an_invalid_email_is_rejected(): void
    {
        $survey = $this->surveyWith([$this->question('q_email')]);

        $this->submit($survey, [0 => 'esto-no-es-un-correo'])->assertSessionHasErrors('answers.0');
        $this->assertDatabaseCount('responses', 0);

        $this->submit($survey, [0 => 'persona@correo.com'])->assertSessionHasNoErrors();
    }

    public function test_a_value_outside_the_scale_is_rejected(): void
    {
        $survey = $this->surveyWith([$this->question('q_numeric', ['min' => 1, 'max' => 10])]);

        $this->submit($survey, [0 => 99999])->assertSessionHasErrors('answers.0');
        $this->submit($survey, [0 => 0])->assertSessionHasErrors('answers.0');
        $this->submit($survey, [0 => 'siete'])->assertSessionHasErrors('answers.0');

        $this->assertDatabaseCount('responses', 0);

        $this->submit($survey, [0 => 7])->assertSessionHasNoErrors();
    }

    public function test_an_option_that_does_not_exist_is_rejected(): void
    {
        $survey = $this->surveyWith([$this->question('q_radio', ['options' => ['A', 'B']])]);

        $this->submit($survey, [0 => 'OpcionQueNoExiste'])->assertSessionHasErrors('answers.0');
        $this->assertDatabaseCount('responses', 0);

        $this->submit($survey, [0 => 'B'])->assertSessionHasNoErrors();
    }

    public function test_checkboxes_only_accept_declared_options(): void
    {
        $survey = $this->surveyWith([$this->question('q_check', ['options' => ['A', 'B', 'C']])]);

        $this->submit($survey, [0 => ['A', 'Inventada']])->assertSessionHasErrors('answers.0');
        $this->submit($survey, [0 => ['A', 'C']])->assertSessionHasNoErrors();
    }

    public function test_yes_no_only_accepts_its_two_values(): void
    {
        $survey = $this->surveyWith([$this->question('q_yesno')]);

        $this->submit($survey, [0 => 'Quizas'])->assertSessionHasErrors('answers.0');
        $this->submit($survey, [0 => 'Sí'])->assertSessionHasNoErrors();
    }

    public function test_nps_stays_within_zero_and_ten(): void
    {
        $survey = $this->surveyWith([$this->question('q_nps')]);

        $this->submit($survey, [0 => 11])->assertSessionHasErrors('answers.0');
        $this->submit($survey, [0 => 0])->assertSessionHasNoErrors();
    }

    public function test_the_matrix_rejects_columns_that_do_not_exist(): void
    {
        $survey = $this->surveyWith([
            $this->question('q_matrix', ['options' => ['Malo', 'Bueno'], 'rows' => ['Fila A', 'Fila B']]),
        ]);

        $this->submit($survey, [0 => [0 => 'Excelente']])->assertSessionHasErrors('answers.0');
        $this->submit($survey, [0 => [0 => 'Bueno', 1 => 'Malo']])->assertSessionHasNoErrors();
    }

    public function test_the_ranking_requires_distinct_positions(): void
    {
        $survey = $this->surveyWith([$this->question('q_ranking', ['options' => ['A', 'B', 'C']])]);

        // Dos opciones compartiendo el puesto 1
        $this->submit($survey, [0 => [1, 1, 3]])->assertSessionHasErrors('answers.0');
        // Falta una opcion
        $this->submit($survey, [0 => [1, 2]])->assertSessionHasErrors('answers.0');

        $this->submit($survey, [0 => [2, 1, 3]])->assertSessionHasNoErrors();
    }

    public function test_valid_answers_are_stored_untouched(): void
    {
        $survey = $this->surveyWith([
            $this->question('q_email', ['required' => true], 0),
            $this->question('q_numeric', ['min' => 1, 'max' => 10], 1),
        ]);

        $this->submit($survey, [0 => 'persona@correo.com', 1 => 8])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $this->assertDatabaseHas('answers', ['block_id' => 'q0', 'value' => 'persona@correo.com']);
        $this->assertDatabaseHas('answers', ['block_id' => 'q1', 'value' => '8']);
    }
}
