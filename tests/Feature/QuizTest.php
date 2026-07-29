<?php

namespace Tests\Feature;

use App\Models\Response;
use App\Models\Survey;
use App\Models\User;
use App\Support\QuizGrader;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QuizTest extends TestCase
{
    use RefreshDatabase;

    private function examen(array $quiz = ['enabled' => true]): Survey
    {
        return Survey::create([
            'user_id' => User::factory()->create()->id,
            'title' => 'Examen',
            'status' => 'published',
            'response_mode' => 'anonymous',
            'allow_multiple_responses' => true,
            'is_public' => true,
            'visibility' => 'public',
            'settings_json' => ['quiz' => $quiz],
            'builder_state' => ['v' => 2, 'page' => null, 'blocks' => [
                ['id' => 'q0', 'kind' => 'q_radio', 'x' => 0, 'y' => 0, 'w' => 300,
                    'props' => ['html' => 'Capital de Francia', 'options' => ['París', 'Roma'],
                        'points' => 2, 'correct' => 'París', 'feedback' => 'Es París.']],
                ['id' => 'q1', 'kind' => 'q_numeric', 'x' => 0, 'y' => 80, 'w' => 300,
                    'props' => ['html' => '2 + 2', 'min' => 1, 'max' => 10,
                        'points' => 3, 'correct' => 4]],
                ['id' => 'q2', 'kind' => 'q_text', 'x' => 0, 'y' => 160, 'w' => 300,
                    'props' => ['html' => 'Sin puntaje', 'points' => 0]],
            ]],
        ]);
    }

    public function test_it_grades_and_stores_the_score(): void
    {
        $survey = $this->examen();

        $this->post(route('surveys.public.submit', $survey->share_token), [
            'answers' => [0 => 'París', 1 => 4, 2 => 'lo que sea'],
        ])->assertRedirect();

        $r = Response::firstOrFail();

        $this->assertSame(5.0, $r->score);
        $this->assertSame(5.0, $r->max_score);
    }

    public function test_a_wrong_answer_does_not_add_points(): void
    {
        $survey = $this->examen();

        $this->post(route('surveys.public.submit', $survey->share_token), [
            'answers' => [0 => 'Roma', 1 => 4],
        ]);

        $r = Response::firstOrFail();

        $this->assertSame(3.0, $r->score);
        $this->assertSame(5.0, $r->max_score);
    }

    public function test_questions_without_points_stay_out_of_the_total(): void
    {
        $survey = $this->examen();

        $this->post(route('surveys.public.submit', $survey->share_token), ['answers' => [0 => 'París']]);

        // q2 tiene 0 puntos: no suma al maximo
        $this->assertSame(5.0, Response::firstOrFail()->max_score);
    }

    public function test_a_plain_survey_is_not_graded(): void
    {
        $survey = $this->examen(['enabled' => false]);

        $this->post(route('surveys.public.submit', $survey->share_token), ['answers' => [0 => 'París']]);

        $r = Response::firstOrFail();

        $this->assertNull($r->score);
        $this->assertNull($r->max_score);
    }

    public function test_the_score_screen_is_shown(): void
    {
        $survey = $this->examen();

        $this->post(route('surveys.public.submit', $survey->share_token), [
            'answers' => [0 => 'París', 1 => 4],
        ])->assertSessionHas('quiz_result');

        $this->followingRedirects()
            ->post(route('surveys.public.submit', $survey->share_token), ['answers' => [0 => 'París', 1 => 4]])
            ->assertOk()
            ->assertSee('100')
            ->assertSee('Excelente');
    }

    public function test_the_answer_key_is_not_leaked_unless_it_is_enabled(): void
    {
        $survey = $this->examen(['enabled' => true, 'showScore' => true, 'showAnswers' => false]);

        $html = $this->followingRedirects()
            ->post(route('surveys.public.submit', $survey->share_token), ['answers' => [0 => 'Roma', 1 => 9]])
            ->getContent();

        // Se ve la nota pero no que la correcta era París
        $this->assertStringContainsString('0%', $html);
        $this->assertStringNotContainsString('esperado:', $html);
    }

    public function test_checkboxes_need_the_whole_set(): void
    {
        $r = QuizGrader::grade([
            ['id' => 'c', 'kind' => 'q_check', 'props' => ['points' => 1, 'correct' => ['A', 'B']]],
        ], [0 => ['A']]);

        $this->assertSame(0.0, $r['score']);

        $completo = QuizGrader::grade([
            ['id' => 'c', 'kind' => 'q_check', 'props' => ['points' => 1, 'correct' => ['A', 'B']]],
        ], [0 => ['B', 'A']]);

        // El orden no importa, el conjunto si
        $this->assertSame(1.0, $completo['score']);
    }

    public function test_text_is_compared_without_case_or_stray_spaces(): void
    {
        $bloques = [['id' => 't', 'kind' => 'q_text', 'props' => ['points' => 1, 'correct' => 'París']]];

        $this->assertSame(1.0, QuizGrader::grade($bloques, [0 => '  parís '])['score']);
        $this->assertSame(0.0, QuizGrader::grade($bloques, [0 => 'Roma'])['score']);
    }

    public function test_percentage_survives_a_quiz_with_no_points(): void
    {
        $this->assertSame(0, QuizGrader::percentage(0, 0));
        $this->assertSame(67, QuizGrader::percentage(2, 3));
    }
}
