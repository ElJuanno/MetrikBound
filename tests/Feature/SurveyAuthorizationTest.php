<?php

namespace Tests\Feature;

use App\Models\Survey;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SurveyAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    private function makeSurvey(User $owner, string $status = 'draft'): Survey
    {
        return Survey::create([
            'user_id' => $owner->id,
            'title' => 'Encuesta de prueba',
            'description' => null,
            'status' => $status,
            'response_mode' => 'anonymous',
            'allow_multiple_responses' => true,
            'is_public' => true,
            'visibility' => 'public',
            'builder_state' => ['v' => 2, 'page' => null, 'blocks' => []],
        ]);
    }

    public function test_a_user_cannot_open_the_builder_of_another_users_survey(): void
    {
        $survey = $this->makeSurvey(User::factory()->create());

        $this->actingAs(User::factory()->create())
            ->get(route('builder.edit', $survey))
            ->assertForbidden();
    }

    public function test_a_user_cannot_autosave_another_users_survey(): void
    {
        $owner = User::factory()->create();
        $survey = $this->makeSurvey($owner);

        $this->actingAs(User::factory()->create())
            ->postJson(route('builder.autosave', $survey), [
                'builder_state' => ['v' => 2, 'page' => null, 'blocks' => [['kind' => 'title']]],
            ])
            ->assertForbidden();

        $this->assertSame([], $survey->fresh()->builder_state['blocks']);
    }

    public function test_publishing_rebuilds_the_normalized_projection(): void
    {
        $owner = User::factory()->create();
        $survey = $this->makeSurvey($owner);

        $survey->builder_state = ['v' => 2, 'page' => null, 'blocks' => [
            ['id' => 'b1', 'kind' => 'title', 'x' => 0, 'y' => 0, 'w' => 300, 'props' => ['html' => 'Hola']],
            ['id' => 'b2', 'kind' => 'q_radio', 'x' => 0, 'y' => 60, 'w' => 300,
                'props' => ['html' => '¿Color?', 'options' => ['Rojo', 'Azul'], 'required' => true]],
        ]];
        $survey->save();

        // Editar no debe tocar las tablas normalizadas
        $this->assertDatabaseCount('survey_blocks', 0);

        $this->actingAs($owner)->post(route('surveys.publish', $survey))->assertRedirect();

        $this->assertDatabaseCount('survey_blocks', 2);
        $this->assertDatabaseCount('questions', 1);
        $this->assertDatabaseCount('question_options', 2);
        $this->assertDatabaseHas('questions', ['type' => 'radio', 'title' => '¿Color?', 'is_required' => true]);
    }

    public function test_republishing_does_not_duplicate_the_projection(): void
    {
        $owner = User::factory()->create();
        $survey = $this->makeSurvey($owner);
        $survey->builder_state = ['v' => 2, 'page' => null, 'blocks' => [
            ['id' => 'b1', 'kind' => 'q_text', 'x' => 0, 'y' => 0, 'w' => 300, 'props' => ['html' => 'Nombre']],
        ]];
        $survey->save();

        $this->actingAs($owner)->post(route('surveys.publish', $survey));
        $this->actingAs($owner)->post(route('surveys.publish', $survey));

        $this->assertDatabaseCount('survey_blocks', 1);
        $this->assertDatabaseCount('questions', 1);
    }

    public function test_the_owner_can_autosave_their_own_survey(): void
    {
        $owner = User::factory()->create();
        $survey = $this->makeSurvey($owner);

        $this->actingAs($owner)
            ->postJson(route('builder.autosave', $survey), [
                'builder_state' => ['v' => 2, 'page' => null, 'blocks' => [['kind' => 'title']]],
            ])
            ->assertOk();

        $this->assertCount(1, $survey->fresh()->builder_state['blocks']);
    }

    public function test_autosave_rejects_a_payload_without_builder_state(): void
    {
        $owner = User::factory()->create();
        $survey = $this->makeSurvey($owner);

        $this->actingAs($owner)
            ->postJson(route('builder.autosave', $survey), [])
            ->assertStatus(422);
    }

    public function test_a_guest_cannot_preview_an_unpublished_survey_with_the_mode_parameter(): void
    {
        $survey = $this->makeSurvey(User::factory()->create());

        $this->get(route('surveys.public.show', $survey->share_token).'?mode=anon')
            ->assertNotFound();
    }

    public function test_a_guest_cannot_submit_to_an_unpublished_survey_with_the_mode_parameter(): void
    {
        $survey = $this->makeSurvey(User::factory()->create());

        $this->post(route('surveys.public.submit', $survey->share_token).'?mode=anon', ['answers' => []])
            ->assertNotFound();

        $this->assertDatabaseCount('responses', 0);
    }

    public function test_the_owner_can_preview_their_unpublished_survey(): void
    {
        $owner = User::factory()->create();
        $survey = $this->makeSurvey($owner);

        $this->actingAs($owner)
            ->get(route('surveys.public.show', $survey->share_token).'?mode=anon')
            ->assertOk();
    }

    public function test_a_published_survey_stays_publicly_reachable(): void
    {
        $survey = $this->makeSurvey(User::factory()->create(), 'published');

        $this->get(route('surveys.public.show', $survey->share_token))
            ->assertOk();
    }
}
