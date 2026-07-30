<?php

namespace Tests\Feature;

use App\Models\Survey;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Que ve quien responde despues de entregar.
 *
 * QuizGrader leia settings_json.quiz.showAnswers y no lo escribia nadie, asi
 * que el detalle corregido no se mostraba nunca y el comentario que se
 * escribe por pregunta no llegaba a verse jamas.
 */
class VerCorreccionTest extends TestCase
{
    use RefreshDatabase;

    private function examen(User $autor): Survey
    {
        return Survey::create([
            'user_id' => $autor->id,
            'title' => 'Examen',
            'status' => 'published',
            'response_mode' => 'anonymous',
            'allow_multiple_responses' => true,
            'is_public' => true,
            'visibility' => 'public',
            'builder_state' => ['v' => 2, 'page' => null, 'blocks' => [
                ['id' => 'q1', 'kind' => 'q_radio', 'x' => 0, 'y' => 0, 'w' => 400,
                    'props' => ['html' => '¿Capital de Francia?', 'options' => ['Madrid', 'París'],
                        'points' => 5, 'correct' => 'París',
                        'feedback' => 'Lo es desde el año 987.', 'page' => 0]],
            ]],
        ]);
    }

    /** Falla a proposito, para que haya algo que explicar. */
    private function fallar(Survey $survey)
    {
        return $this->post(route('surveys.public.submit', $survey->share_token), [
            'answers' => [0 => 'Madrid'],
        ]);
    }

    public function test_by_default_the_score_shows_but_not_the_answer_key(): void
    {
        $survey = $this->examen(User::factory()->create());

        $this->fallar($survey);

        $resultado = session('quiz_result');

        $this->assertNotNull($resultado, 'Deberia mostrarse la nota');
        $this->assertSame(0.0, (float) $resultado['score']);
        $this->assertSame([], $resultado['detalle'], 'La clave no se muestra si no se pidio');
    }

    public function test_the_owner_can_turn_the_corrected_detail_on(): void
    {
        $autor = User::factory()->create();
        $survey = $this->examen($autor);

        $this->actingAs($autor)
            ->put(route('surveys.quizSettings', $survey), ['show_score' => 1, 'show_answers' => 1])
            ->assertRedirect();

        auth()->logout();
        session()->flush();

        $this->fallar($survey->fresh());

        $detalle = session('quiz_result')['detalle'];

        $this->assertNotEmpty($detalle, 'Con la opcion puesta tiene que venir el detalle');

        $fila = reset($detalle);

        $this->assertFalse($fila['correcta']);
        $this->assertSame('París', $fila['esperado']);
        $this->assertSame('Lo es desde el año 987.', $fila['feedback']);
        $this->assertSame('¿Capital de Francia?', $fila['pregunta'], 'Cada linea dice de que pregunta habla');
    }

    public function test_the_owner_can_hide_the_score_entirely(): void
    {
        $autor = User::factory()->create();
        $survey = $this->examen($autor);

        $this->actingAs($autor)
            ->put(route('surveys.quizSettings', $survey), ['show_score' => 0, 'show_answers' => 0])
            ->assertRedirect();

        auth()->logout();
        session()->flush();

        $this->fallar($survey->fresh());

        $this->assertNull(session('quiz_result'), 'Con la nota apagada no se muestra nada');
    }

    public function test_only_the_owner_changes_it(): void
    {
        $survey = $this->examen(User::factory()->create());

        $this->actingAs(User::factory()->create())
            ->put(route('surveys.quizSettings', $survey), ['show_answers' => 1])
            ->assertForbidden();
    }

    /** El panel solo aparece si la encuesta es un examen. */
    public function test_the_panel_only_shows_on_exams(): void
    {
        $autor = User::factory()->create();

        $examen = $this->examen($autor);
        $this->actingAs($autor)->get(route('results.show', $examen))
            ->assertOk()->assertSee('Al terminar el examen');

        $normal = $this->examen($autor);
        $normal->update(['builder_state' => ['v' => 2, 'page' => null, 'blocks' => [
            ['id' => 'n1', 'kind' => 'q_text', 'x' => 0, 'y' => 0, 'w' => 400,
                'props' => ['html' => '¿Que tal?', 'page' => 0]],
        ]]]);

        $this->actingAs($autor)->get(route('results.show', $normal))
            ->assertOk()->assertDontSee('Al terminar el examen');
    }
}
