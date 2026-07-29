<?php

namespace Tests\Feature;

use App\Models\Survey;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SurveyScheduleTest extends TestCase
{
    use RefreshDatabase;

    private function survey(array $extra = []): Survey
    {
        return Survey::create(array_merge([
            'user_id' => User::factory()->create()->id,
            'title' => 'Con fecha',
            'status' => 'published',
            'response_mode' => 'anonymous',
            'allow_multiple_responses' => true,
            'is_public' => true,
            'visibility' => 'public',
            'builder_state' => ['v' => 2, 'page' => null, 'blocks' => [
                ['id' => 'q0', 'kind' => 'q_text', 'x' => 0, 'y' => 0, 'w' => 300, 'props' => ['html' => 'Hola']],
            ]],
        ], $extra));
    }

    public function test_the_dates_are_actually_saved(): void
    {
        $survey = $this->survey();

        // No estaban en $fillable: antes se descartaban en silencio
        $this->actingAs($survey->user)
            ->put(route('surveys.schedule', $survey), [
                'starts_at' => '2026-08-01 09:00',
                'ends_at' => '2026-08-31 18:00',
            ])->assertRedirect();

        $survey->refresh();

        $this->assertSame('2026-08-01 09:00', $survey->starts_at->format('Y-m-d H:i'));
        $this->assertSame('2026-08-31 18:00', $survey->ends_at->format('Y-m-d H:i'));
    }

    public function test_closing_before_opening_is_rejected(): void
    {
        $survey = $this->survey();

        $this->actingAs($survey->user)
            ->put(route('surveys.schedule', $survey), [
                'starts_at' => '2026-08-31 09:00',
                'ends_at' => '2026-08-01 09:00',
            ])->assertSessionHasErrors('ends_at');
    }

    public function test_a_closed_survey_shows_when_it_closed_instead_of_an_error(): void
    {
        $survey = $this->survey(['ends_at' => now()->subDay()]);

        $this->get(route('surveys.public.show', $survey->share_token))
            ->assertStatus(403)
            ->assertSee('Esta encuesta ya cerró')
            ->assertSee($survey->title);
    }

    public function test_a_closed_survey_rejects_submissions(): void
    {
        $survey = $this->survey(['ends_at' => now()->subDay()]);

        $this->post(route('surveys.public.submit', $survey->share_token), ['answers' => [0 => 'tarde']])
            ->assertStatus(403);

        $this->assertDatabaseCount('responses', 0);
    }

    public function test_a_scheduled_survey_says_when_it_opens(): void
    {
        $survey = $this->survey(['starts_at' => now()->addDays(3)]);

        $this->get(route('surveys.public.show', $survey->share_token))
            ->assertStatus(403)
            ->assertSee('Todavía no está abierta');
    }

    public function test_inside_the_window_it_works_normally(): void
    {
        $survey = $this->survey(['starts_at' => now()->subDay(), 'ends_at' => now()->addDay()]);

        $this->get(route('surveys.public.show', $survey->share_token))->assertOk();
        $this->post(route('surveys.public.submit', $survey->share_token), ['answers' => [0 => 'a tiempo']])
            ->assertRedirect();

        $this->assertDatabaseCount('responses', 1);
    }

    public function test_clearing_the_dates_reopens_it(): void
    {
        $survey = $this->survey(['ends_at' => now()->subDay()]);

        $this->actingAs($survey->user)
            ->put(route('surveys.schedule', $survey), ['starts_at' => null, 'ends_at' => null]);

        $this->get(route('surveys.public.show', $survey->share_token))->assertOk();
    }

    public function test_only_the_owner_can_change_the_window(): void
    {
        $survey = $this->survey();

        $this->actingAs(User::factory()->create())
            ->put(route('surveys.schedule', $survey), ['ends_at' => now()->addDay()->toDateTimeString()])
            ->assertForbidden();
    }
}
