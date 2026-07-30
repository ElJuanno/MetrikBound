<?php

namespace Tests\Feature;

use App\Models\Response;
use App\Models\Survey;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * El camino completo de un examen, tal como lo recorre una persona.
 *
 * Se hace por las rutas de verdad y no tocando el modelo: crear, poner
 * puntos y respuesta correcta desde el editor, publicar, responder y ver la
 * nota. Si algun eslabon no esta conectado, aqui se ve.
 */
class FlujoExamenTest extends TestCase
{
    use RefreshDatabase;

    private function preguntas(): array
    {
        return [
            [
                'id' => 'p1',
                'kind' => 'q_radio',
                'x' => 70, 'y' => 120, 'w' => 654, 'h' => 300,
                'props' => [
                    'html' => '¿Cual es la capital de Francia?',
                    'options' => ['Madrid', 'París', 'Roma'],
                    'points' => 4,
                    'correct' => 'París',
                    'feedback' => 'París es la capital desde 987.',
                    'page' => 0,
                ],
            ],
            [
                'id' => 'p2',
                'kind' => 'q_numeric',
                'x' => 70, 'y' => 460, 'w' => 654, 'h' => 120,
                'props' => [
                    'html' => '¿Cuantos lados tiene un hexagono?',
                    'points' => 6,
                    'correct' => '6',
                    'feedback' => 'Hexa significa seis.',
                    'page' => 0,
                ],
            ],
        ];
    }

    /** Crea la encuesta y le mete las preguntas por el camino real. */
    private function montarExamen(User $autor): Survey
    {
        $this->actingAs($autor)
            ->post(route('surveys.store'), [
                'title' => 'Examen de geografia',
                'description' => 'Dos preguntas.',
            ])
            ->assertRedirect();

        $survey = Survey::where('user_id', $autor->id)->firstOrFail();

        // El unico camino de escritura del editor
        $this->actingAs($autor)
            ->postJson(route('builder.autosave', $survey), [
                'builder_state' => [
                    'v' => 2,
                    'page' => null,
                    'blocks' => $this->preguntas(),
                ],
            ])
            ->assertOk();

        return $survey->fresh();
    }

    public function test_the_editor_saves_points_and_the_answer_key(): void
    {
        $survey = $this->montarExamen(User::factory()->create());

        $bloques = $survey->builder_state['blocks'];

        $this->assertSame(4, $bloques[0]['props']['points']);
        $this->assertSame('París', $bloques[0]['props']['correct']);
        $this->assertSame('Hexa significa seis.', $bloques[1]['props']['feedback']);
    }

    /**
     * Con las preguntas puntuadas, la encuesta tendria que corregir.
     *
     * Este es el eslabon que decide si la funcion existe o no para quien la
     * usa: sin el, poner puntos y respuesta correcta no hace nada.
     */
    public function test_a_survey_with_scored_questions_actually_grades(): void
    {
        $autor = User::factory()->create();
        $survey = $this->montarExamen($autor);

        $this->actingAs($autor)->post(route('surveys.publish', $survey))->assertRedirect();

        // Una respuesta con la primera bien y la segunda mal
        $this->post(route('surveys.public.submit', $survey->fresh()->share_token), [
            'answers' => [0 => 'París', 1 => '4'],
        ])->assertRedirect();

        $respuesta = Response::firstOrFail();

        $this->assertNotNull(
            $respuesta->score,
            'La respuesta se guardo sin nota: las preguntas tienen puntos y respuesta correcta, '
            .'pero la encuesta no se corrige.'
        );

        $this->assertSame(4.0, (float) $respuesta->score);
        $this->assertSame(10.0, (float) $respuesta->max_score);
    }

    /**
     * Una pregunta de casillas con varias correctas se puede acertar.
     *
     * El corrector exige que coincida el conjunto entero, pero el editor solo
     * dejaba marcar una en el desplegable: la clave se guardaba con un solo
     * valor y la pregunta era imposible de acertar respondiendola bien.
     */
    public function test_a_multiple_answer_question_can_be_got_right(): void
    {
        $autor = User::factory()->create();

        $this->actingAs($autor)
            ->post(route('surveys.store'), ['title' => 'Examen de casillas'])
            ->assertRedirect();

        $survey = Survey::where('user_id', $autor->id)->firstOrFail();

        $this->actingAs($autor)
            ->postJson(route('builder.autosave', $survey), [
                'builder_state' => ['v' => 2, 'page' => null, 'blocks' => [[
                    'id' => 'c1',
                    'kind' => 'q_check',
                    'x' => 70, 'y' => 120, 'w' => 654, 'h' => 260,
                    'props' => [
                        'html' => '¿Cuales son paises?',
                        'options' => ['París', 'España', 'Portugal'],
                        'points' => 5,
                        'correct' => ['España', 'Portugal'],
                        'page' => 0,
                    ],
                ]]],
            ])->assertOk();

        $this->actingAs($autor)->post(route('surveys.publish', $survey))->assertRedirect();

        // Las dos correctas, en otro orden que la clave
        $this->post(route('surveys.public.submit', $survey->fresh()->share_token), [
            'answers' => [0 => ['Portugal', 'España']],
        ])->assertRedirect();

        $respuesta = Response::firstOrFail();

        $this->assertSame(5.0, (float) $respuesta->score, 'Acertar las dos deberia dar los 5 puntos');
        $this->assertSame(5.0, (float) $respuesta->max_score);
    }

    /** Marcar de menos no puntua: el conjunto tiene que coincidir. */
    public function test_getting_only_part_of_a_multiple_answer_scores_nothing(): void
    {
        $autor = User::factory()->create();

        $this->actingAs($autor)->post(route('surveys.store'), ['title' => 'Parcial'])->assertRedirect();
        $survey = Survey::where('user_id', $autor->id)->firstOrFail();

        $this->actingAs($autor)
            ->postJson(route('builder.autosave', $survey), [
                'builder_state' => ['v' => 2, 'page' => null, 'blocks' => [[
                    'id' => 'c1', 'kind' => 'q_check',
                    'x' => 70, 'y' => 120, 'w' => 654, 'h' => 260,
                    'props' => ['html' => '¿Cuales?', 'options' => ['A', 'B', 'C'],
                        'points' => 5, 'correct' => ['A', 'B'], 'page' => 0],
                ]]],
            ])->assertOk();

        $this->actingAs($autor)->post(route('surveys.publish', $survey))->assertRedirect();

        $this->post(route('surveys.public.submit', $survey->fresh()->share_token), [
            'answers' => [0 => ['A']],
        ])->assertRedirect();

        $this->assertSame(0.0, (float) Response::firstOrFail()->score);
    }

    /**
     * Una encuesta normal no se convierte en examen por accidente.
     *
     * El examen se deduce de las preguntas, asi que hay que comprobar que sin
     * puntos no se corrige nada.
     */
    public function test_a_survey_without_points_is_not_graded(): void
    {
        $autor = User::factory()->create();

        $this->actingAs($autor)->post(route('surveys.store'), ['title' => 'Encuesta normal'])->assertRedirect();
        $survey = Survey::where('user_id', $autor->id)->firstOrFail();

        $this->actingAs($autor)
            ->postJson(route('builder.autosave', $survey), [
                'builder_state' => ['v' => 2, 'page' => null, 'blocks' => [[
                    'id' => 'n1', 'kind' => 'q_radio',
                    'x' => 70, 'y' => 120, 'w' => 654, 'h' => 200,
                    'props' => ['html' => '¿Que tal?', 'options' => ['Bien', 'Mal'], 'page' => 0],
                ]]],
            ])->assertOk();

        $this->actingAs($autor)->post(route('surveys.publish', $survey))->assertRedirect();

        $this->post(route('surveys.public.submit', $survey->fresh()->share_token), [
            'answers' => [0 => 'Bien'],
        ])->assertRedirect();

        $this->assertNull(Response::firstOrFail()->score, 'Sin puntos no hay nota');
    }

    /** Y quien responde tiene que enterarse de su nota. */
    public function test_the_respondent_is_told_their_score(): void
    {
        $autor = User::factory()->create();
        $survey = $this->montarExamen($autor);

        $this->actingAs($autor)->post(route('surveys.publish', $survey))->assertRedirect();

        $this->post(route('surveys.public.submit', $survey->fresh()->share_token), [
            'answers' => [0 => 'París', 1 => '6'],
        ])->assertSessionHas('quiz_result');
    }
}
