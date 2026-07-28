<?php

namespace Tests\Feature;

use App\Models\Response;
use App\Models\Survey;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Antes del throttle, el unico freno del envio publico era el guard de
 * respuesta duplicada, que solo actua si allow_multiple_responses esta en
 * false y se esquiva cambiando de IP. Una encuesta con respuestas multiples
 * quedaba abierta a inundacion.
 */
class PublicSubmitThrottleTest extends TestCase
{
    use RefreshDatabase;

    private function publishedSurvey(): Survey
    {
        return Survey::create([
            'user_id' => User::factory()->create()->id,
            'title' => 'Encuesta abierta',
            'status' => 'published',
            'response_mode' => 'anonymous',
            'allow_multiple_responses' => true,
            'is_public' => true,
            'visibility' => 'public',
            'builder_state' => ['v' => 2, 'page' => null, 'blocks' => [
                ['id' => 'b1', 'kind' => 'q_text', 'x' => 0, 'y' => 0, 'w' => 300, 'props' => ['html' => 'Nombre']],
            ]],
        ]);
    }

    public function test_the_public_submit_is_throttled(): void
    {
        $survey = $this->publishedSurvey();
        $url = route('surveys.public.submit', $survey->share_token);

        // El limite corto es de 6 por minuto
        for ($i = 0; $i < 6; $i++) {
            $this->post($url, ['answers' => [0 => "respuesta {$i}"]])
                ->assertRedirect();
        }

        $this->post($url, ['answers' => [0 => 'de mas']])
            ->assertStatus(429);

        $this->assertSame(6, Response::where('survey_id', $survey->id)->count());
    }

    public function test_reading_the_survey_is_not_blocked_by_the_submit_limit(): void
    {
        $survey = $this->publishedSurvey();
        $url = route('surveys.public.submit', $survey->share_token);

        for ($i = 0; $i < 6; $i++) {
            $this->post($url, ['answers' => [0 => 'x']]);
        }

        $this->post($url, ['answers' => [0 => 'x']])->assertStatus(429);

        // Quedarse sin envios no debe dejar a nadie sin poder ver el formulario
        $this->get(route('surveys.public.show', $survey->share_token))->assertOk();
    }

    public function test_the_limit_is_per_client(): void
    {
        $survey = $this->publishedSurvey();
        $url = route('surveys.public.submit', $survey->share_token);

        for ($i = 0; $i < 6; $i++) {
            $this->post($url, ['answers' => [0 => 'x']]);
        }

        $this->post($url, ['answers' => [0 => 'x']])->assertStatus(429);

        // Otra IP arranca con su propio cupo
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.7'])
            ->post($url, ['answers' => [0 => 'desde otra ip']])
            ->assertRedirect();
    }
}
