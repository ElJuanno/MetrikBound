<?php

namespace Tests\Feature;

use App\Models\Answer;
use App\Models\Response;
use App\Models\Survey;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DuplicateSurveyTest extends TestCase
{
    use RefreshDatabase;

    private function surveyConRespuesta(User $owner): Survey
    {
        $survey = Survey::create([
            'user_id' => $owner->id,
            'title' => 'Original',
            'description' => 'Una descripción',
            'status' => 'published',
            'response_mode' => 'registered',
            'allow_multiple_responses' => false,
            'is_public' => true,
            'visibility' => 'public',
            'builder_state' => ['v' => 2, 'page' => ['preset' => 'a3'], 'blocks' => [
                ['id' => 'q0', 'kind' => 'q_yesno', 'x' => 0, 'y' => 0, 'w' => 300,
                    'props' => ['html' => '¿Sí o no?']],
                ['id' => 'q1', 'kind' => 'q_text', 'x' => 0, 'y' => 80, 'w' => 300,
                    'props' => ['html' => 'Detalle', 'page' => 1,
                        'condition' => ['blockId' => 'q0', 'operator' => 'equals', 'value' => 'Sí']],
                ],
            ]],
            'theme_json' => ['primary' => '#123456'],
        ]);

        $response = Response::create([
            'survey_id' => $survey->id,
            'ip_hash' => str_repeat('a', 64),
            'completed_at' => now(),
        ]);

        Answer::create(['response_id' => $response->id, 'block_id' => 'q0', 'value' => 'Sí']);

        return $survey;
    }

    public function test_a_stranger_cannot_duplicate_a_survey(): void
    {
        $survey = $this->surveyConRespuesta(User::factory()->create());

        $this->actingAs(User::factory()->create())
            ->post(route('surveys.duplicate', $survey))
            ->assertForbidden();

        $this->assertSame(1, Survey::count());
    }

    public function test_it_copies_the_content_and_opens_the_copy(): void
    {
        $owner = User::factory()->create();
        $survey = $this->surveyConRespuesta($owner);

        $copia = null;

        $this->actingAs($owner)->post(route('surveys.duplicate', $survey))
            ->assertRedirect();

        $copia = Survey::where('id', '!=', $survey->id)->firstOrFail();

        $this->assertSame('Original (copia)', $copia->title);
        $this->assertSame($survey->description, $copia->description);
        // assertEquals y no assertSame: MySQL normaliza el orden de las claves
        // en columnas JSON, asi que comparar orden no dice nada util.
        $this->assertEquals($survey->fresh()->builder_state, $copia->builder_state);
        $this->assertEquals($survey->fresh()->theme_json, $copia->theme_json);
        $this->assertSame('registered', $copia->response_mode);
        $this->assertFalse((bool) $copia->allow_multiple_responses);
    }

    public function test_the_copy_is_a_draft_with_its_own_link(): void
    {
        $owner = User::factory()->create();
        $survey = $this->surveyConRespuesta($owner);

        $this->actingAs($owner)->post(route('surveys.duplicate', $survey));

        $copia = Survey::where('id', '!=', $survey->id)->firstOrFail();

        // Publicar la copia es decision de quien copia, no se hereda
        $this->assertSame('draft', $copia->status);
        $this->assertNotSame($survey->share_token, $copia->share_token);
        $this->assertNotEmpty($copia->share_token);
    }

    public function test_the_responses_stay_with_the_original(): void
    {
        $owner = User::factory()->create();
        $survey = $this->surveyConRespuesta($owner);

        $this->actingAs($owner)->post(route('surveys.duplicate', $survey));

        $copia = Survey::where('id', '!=', $survey->id)->firstOrFail();

        $this->assertSame(1, Response::where('survey_id', $survey->id)->count());
        $this->assertSame(0, Response::where('survey_id', $copia->id)->count());
    }

    public function test_conditions_keep_pointing_at_blocks_of_the_copy(): void
    {
        $owner = User::factory()->create();
        $survey = $this->surveyConRespuesta($owner);

        $this->actingAs($owner)->post(route('surveys.duplicate', $survey));

        $copia = Survey::where('id', '!=', $survey->id)->firstOrFail();
        $bloques = $copia->builder_state['blocks'];

        $referido = $bloques[1]['props']['condition']['blockId'];
        $ids = array_column($bloques, 'id');

        // Si se regeneraran los ids sin reescribir las condiciones, esto rompe
        $this->assertContains($referido, $ids);
    }
}
