<?php

namespace Tests\Feature;

use App\Models\Survey;
use App\Models\SurveyCollaborator;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Un colaborador ve respuestas y nada mas. Lo que importa probar no es que
 * pueda leer, sino todo lo que NO puede hacer.
 */
class CollaboratorTest extends TestCase
{
    use RefreshDatabase;

    private User $dueno;

    private User $colaborador;

    private Survey $survey;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dueno = User::factory()->create();
        $this->colaborador = User::factory()->create(['email' => 'lector@ejemplo.com']);

        $this->survey = Survey::create([
            'user_id' => $this->dueno->id,
            'title' => 'Compartida',
            'status' => 'published',
            'response_mode' => 'anonymous',
            'allow_multiple_responses' => true,
            'is_public' => true,
            'visibility' => 'public',
            'builder_state' => ['v' => 2, 'page' => null, 'blocks' => [
                ['id' => 'q0', 'kind' => 'q_text', 'x' => 0, 'y' => 0, 'w' => 300, 'props' => ['html' => 'Hola']],
            ]],
        ]);
    }

    private function darAcceso(): void
    {
        SurveyCollaborator::create([
            'survey_id' => $this->survey->id,
            'user_id' => $this->colaborador->id,
            'role' => 'viewer',
            'created_at' => now(),
        ]);
    }

    public function test_the_owner_can_share_by_email(): void
    {
        $this->actingAs($this->dueno)
            ->post(route('collaborators.store', $this->survey), ['email' => 'lector@ejemplo.com'])
            ->assertRedirect();

        $this->assertDatabaseHas('survey_collaborators', [
            'survey_id' => $this->survey->id,
            'user_id' => $this->colaborador->id,
            'role' => 'viewer',
        ]);
    }

    public function test_sharing_with_an_unknown_email_explains_why(): void
    {
        $this->actingAs($this->dueno)
            ->post(route('collaborators.store', $this->survey), ['email' => 'nadie@ejemplo.com'])
            ->assertSessionHasErrors('email');

        $this->assertDatabaseCount('survey_collaborators', 0);
    }

    public function test_sharing_twice_does_not_duplicate(): void
    {
        $this->actingAs($this->dueno)->post(route('collaborators.store', $this->survey), ['email' => 'lector@ejemplo.com']);
        $this->actingAs($this->dueno)->post(route('collaborators.store', $this->survey), ['email' => 'lector@ejemplo.com']);

        $this->assertDatabaseCount('survey_collaborators', 1);
    }

    public function test_a_collaborator_can_read_results_and_export(): void
    {
        $this->darAcceso();

        $this->actingAs($this->colaborador)->get(route('results.show', $this->survey))->assertOk();
        $this->actingAs($this->colaborador)->get(route('results.export', $this->survey))->assertOk();
    }

    public function test_a_collaborator_sees_the_survey_in_their_results_list(): void
    {
        $this->darAcceso();

        $this->actingAs($this->colaborador)
            ->get(route('results.index'))
            ->assertOk()
            ->assertSee('Compartida');
    }

    public function test_a_collaborator_cannot_open_the_builder(): void
    {
        $this->darAcceso();

        $this->actingAs($this->colaborador)->get(route('builder.edit', $this->survey))->assertForbidden();
    }

    public function test_a_collaborator_cannot_autosave(): void
    {
        $this->darAcceso();

        $this->actingAs($this->colaborador)
            ->postJson(route('builder.autosave', $this->survey), [
                'builder_state' => ['v' => 2, 'page' => null, 'blocks' => []],
            ])
            ->assertForbidden();
    }

    public function test_a_collaborator_cannot_publish_duplicate_or_delete(): void
    {
        $this->darAcceso();

        $this->actingAs($this->colaborador)->post(route('surveys.publish', $this->survey))->assertForbidden();
        $this->actingAs($this->colaborador)->post(route('surveys.duplicate', $this->survey))->assertForbidden();
        $this->actingAs($this->colaborador)->delete(route('surveys.destroy', $this->survey))->assertForbidden();

        $this->assertDatabaseHas('surveys', ['id' => $this->survey->id]);
    }

    public function test_a_collaborator_cannot_invite_others(): void
    {
        $this->darAcceso();

        $otro = User::factory()->create(['email' => 'tercero@ejemplo.com']);

        // Si pudiera, el dueno perderia el control de quien ve las respuestas
        $this->actingAs($this->colaborador)
            ->post(route('collaborators.store', $this->survey), ['email' => $otro->email])
            ->assertForbidden();

        $this->assertDatabaseMissing('survey_collaborators', ['user_id' => $otro->id]);
    }

    public function test_a_collaborator_cannot_remove_other_collaborators(): void
    {
        $this->darAcceso();

        $this->actingAs($this->colaborador)
            ->delete(route('collaborators.destroy', [$this->survey, $this->colaborador]))
            ->assertForbidden();

        $this->assertDatabaseCount('survey_collaborators', 1);
    }

    public function test_a_stranger_still_sees_nothing(): void
    {
        $this->darAcceso();

        $this->actingAs(User::factory()->create())
            ->get(route('results.show', $this->survey))
            ->assertForbidden();
    }

    public function test_the_owner_can_revoke_access(): void
    {
        $this->darAcceso();

        $this->actingAs($this->dueno)
            ->delete(route('collaborators.destroy', [$this->survey, $this->colaborador]))
            ->assertRedirect();

        $this->actingAs($this->colaborador)->get(route('results.show', $this->survey))->assertForbidden();
    }
}
