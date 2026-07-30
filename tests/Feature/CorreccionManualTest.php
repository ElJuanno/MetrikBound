<?php

namespace Tests\Feature;

use App\Models\Response;
use App\Models\Survey;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Corregir a mano una respuesta de texto libre.
 *
 * La correccion automatica compara el texto tal cual: sirve para una opcion
 * elegida de una lista, no para texto escrito. "Nilo", "el Nilo" y "rio Nilo"
 * son la misma respuesta correcta y solo la primera acertaba.
 */
class CorreccionManualTest extends TestCase
{
    use RefreshDatabase;

    private function examenConTexto(User $autor): Survey
    {
        return Survey::create([
            'user_id' => $autor->id,
            'title' => 'Examen con texto',
            'status' => 'published',
            'response_mode' => 'anonymous',
            'allow_multiple_responses' => true,
            'is_public' => true,
            'visibility' => 'public',
            'builder_state' => ['v' => 2, 'page' => null, 'blocks' => [
                ['id' => 'q1', 'kind' => 'q_radio', 'x' => 0, 'y' => 0, 'w' => 400,
                    'props' => ['html' => '¿Capital?', 'options' => ['Madrid', 'París'],
                        'points' => 3, 'correct' => 'París', 'page' => 0]],
                ['id' => 'q2', 'kind' => 'q_text', 'x' => 0, 'y' => 200, 'w' => 400,
                    'props' => ['html' => '¿Que rio pasa por Egipto?',
                        'points' => 5, 'correct' => 'Nilo', 'page' => 0]],
            ]],
        ]);
    }

    /** Responde bien la primera y con otras palabras la segunda. */
    private function responder(Survey $survey, string $texto): Response
    {
        $this->post(route('surveys.public.submit', $survey->share_token), [
            'answers' => [0 => 'París', 1 => $texto],
        ])->assertRedirect();

        return Response::latest('id')->firstOrFail();
    }

    public function test_the_automatic_pass_stores_points_per_answer(): void
    {
        $autor = User::factory()->create();
        $survey = $this->examenConTexto($autor);

        $respuesta = $this->responder($survey, 'Nilo');

        $puntos = $respuesta->answers()->pluck('awarded_points', 'block_id');

        $this->assertSame(3.0, (float) $puntos['q1']);
        $this->assertSame(5.0, (float) $puntos['q2']);
        $this->assertSame(8.0, (float) $respuesta->score);
    }

    /**
     * Escrito de otra forma, la automatica lo da por malo. Es exactamente el
     * caso que obliga a poder corregir despues.
     */
    public function test_a_differently_worded_answer_fails_automatically(): void
    {
        $autor = User::factory()->create();
        $survey = $this->examenConTexto($autor);

        $respuesta = $this->responder($survey, 'el rio Nilo');

        $this->assertSame(3.0, (float) $respuesta->score, 'Solo deberia puntuar la de opcion');
        $this->assertSame(0.0, (float) $respuesta->answers()->where('block_id', 'q2')->value('awarded_points'));
    }

    public function test_the_owner_can_award_the_points_by_hand(): void
    {
        $autor = User::factory()->create();
        $survey = $this->examenConTexto($autor);
        $respuesta = $this->responder($survey, 'el rio Nilo');

        $answer = $respuesta->answers()->where('block_id', 'q2')->firstOrFail();

        $this->actingAs($autor)
            ->put(route('results.grade', [$survey, $answer]), ['awarded_points' => 5])
            ->assertRedirect();

        $this->assertSame(5.0, (float) $answer->fresh()->awarded_points);

        // Y la nota de esa persona se recalcula
        $this->assertSame(8.0, (float) $respuesta->fresh()->score);
    }

    /** Media puntuacion tambien: no todo es acertar o fallar. */
    public function test_partial_credit_works(): void
    {
        $autor = User::factory()->create();
        $survey = $this->examenConTexto($autor);
        $respuesta = $this->responder($survey, 'un rio de africa');

        $answer = $respuesta->answers()->where('block_id', 'q2')->firstOrFail();

        $this->actingAs($autor)
            ->put(route('results.grade', [$survey, $answer]), ['awarded_points' => 2.5])
            ->assertRedirect();

        $this->assertSame(5.5, (float) $respuesta->fresh()->score);
    }

    /** No se pueden dar mas puntos de los que vale la pregunta. */
    public function test_you_cannot_award_more_than_the_question_is_worth(): void
    {
        $autor = User::factory()->create();
        $survey = $this->examenConTexto($autor);
        $respuesta = $this->responder($survey, 'Nilo');
        $answer = $respuesta->answers()->where('block_id', 'q2')->firstOrFail();

        $this->actingAs($autor)
            ->put(route('results.grade', [$survey, $answer]), ['awarded_points' => 99])
            ->assertSessionHasErrors('awarded_points');

        $this->assertSame(5.0, (float) $answer->fresh()->awarded_points);
    }

    public function test_only_the_owner_can_grade(): void
    {
        $autor = User::factory()->create();
        $survey = $this->examenConTexto($autor);
        $respuesta = $this->responder($survey, 'Nilo');
        $answer = $respuesta->answers()->where('block_id', 'q2')->firstOrFail();

        $this->actingAs(User::factory()->create())
            ->put(route('results.grade', [$survey, $answer]), ['awarded_points' => 0])
            ->assertForbidden();
    }

    /**
     * Con el id de una respuesta ajena no se pueden tocar notas de otra
     * encuesta, aunque quien lo intente sea dueno de la suya.
     */
    public function test_you_cannot_grade_an_answer_from_another_survey(): void
    {
        $autor = User::factory()->create();
        $survey = $this->examenConTexto($autor);
        $respuesta = $this->responder($survey, 'Nilo');
        $ajena = $respuesta->answers()->where('block_id', 'q2')->firstOrFail();

        $otro = User::factory()->create();
        $suya = $this->examenConTexto($otro);

        $this->actingAs($otro)
            ->put(route('results.grade', [$suya, $ajena]), ['awarded_points' => 5])
            ->assertNotFound();
    }

    /** La nota de cada persona se ve en la tabla de respondentes. */
    public function test_each_persons_score_is_shown_in_the_results(): void
    {
        $autor = User::factory()->create();
        $survey = $this->examenConTexto($autor);
        $survey->update(['response_mode' => 'registered']);

        $quienResponde = User::factory()->create(['name' => 'Ana Torres']);
        $this->actingAs($quienResponde)
            ->post(route('surveys.public.submit', $survey->share_token), [
                'answers' => [0 => 'París', 1 => 'Nilo'],
            ])->assertRedirect();

        $html = $this->actingAs($autor)
            ->get(route('results.show', $survey))
            ->assertOk()
            ->assertSee('Ana Torres')
            ->getContent();

        // El numero va partido en varias lineas del HTML: se compara sobre el
        // texto con los espacios normalizados, no sobre el marcado.
        $texto = preg_replace('/\s+/', ' ', strip_tags($html));

        $this->assertStringContainsString('8 / 8 · 100%', $texto);
    }
}
