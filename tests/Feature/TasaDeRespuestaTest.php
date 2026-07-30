<?php

namespace Tests\Feature;

use App\Models\Survey;
use App\Models\SurveyView;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Cuanta gente abrio el enlace frente a cuanta respondio.
 *
 * survey_views existia en la primera migracion y no la escribia nadie, asi que
 * la pagina de resultados solo sabia contar respuestas. "0 respuestas" no
 * distingue entre nadie recibio el enlace y lo abrieron y se fueron, y cada
 * caso pide lo contrario: difundir mas o acortar la encuesta.
 */
class TasaDeRespuestaTest extends TestCase
{
    use RefreshDatabase;

    private function encuestaPublicada(User $dueno): Survey
    {
        return Survey::create([
            'user_id' => $dueno->id,
            'title' => 'Encuesta con aperturas',
            'status' => 'published',
            'share_token' => (string) \Illuminate\Support\Str::uuid(),
            'builder_state' => [
                'v' => 2,
                'page' => [],
                'blocks' => [[
                    'id' => 'b1',
                    'kind' => 'q_text',
                    'x' => 0, 'y' => 0, 'w' => 600, 'h' => 90,
                    'props' => ['html' => '¿Tu nombre?'],
                ]],
            ],
        ]);
    }

    public function test_opening_the_public_link_is_counted(): void
    {
        $survey = $this->encuestaPublicada(User::factory()->create());

        $this->get(route('surveys.public.show', $survey->share_token))
            ->assertOk();

        $this->assertSame(1, SurveyView::where('survey_id', $survey->id)->count());
    }

    /** Recargar no es volver a llegar: interesa cuanta gente distinta entro. */
    public function test_reloading_does_not_inflate_the_count(): void
    {
        $survey = $this->encuestaPublicada(User::factory()->create());
        $url = route('surveys.public.show', $survey->share_token);

        $this->get($url);
        $this->get($url);
        $this->get($url);

        $this->assertSame(1, SurveyView::where('survey_id', $survey->id)->count());
    }

    /**
     * El dueno abre su propia encuesta cada vez que la previsualiza desde el
     * builder. Si contara, se llevaria la estadistica entera.
     */
    public function test_the_owner_previewing_is_not_counted(): void
    {
        $dueno = User::factory()->create();
        $survey = $this->encuestaPublicada($dueno);

        $this->actingAs($dueno)
            ->get(route('surveys.public.show', $survey->share_token))
            ->assertOk();

        $this->assertSame(0, SurveyView::where('survey_id', $survey->id)->count());
    }

    /** La IP no se guarda: solo su hash, igual que en responses. */
    public function test_the_raw_ip_is_never_stored(): void
    {
        $survey = $this->encuestaPublicada(User::factory()->create());

        $this->get(route('surveys.public.show', $survey->share_token));

        $vista = SurveyView::where('survey_id', $survey->id)->first();

        $this->assertNotNull($vista);
        $this->assertSame(64, strlen($vista->ip_hash), 'No parece un sha256');
        $this->assertStringNotContainsString('127.0.0.1', $vista->ip_hash);
    }

    public function test_results_show_openings_and_the_rate(): void
    {
        $dueno = User::factory()->create();
        $survey = $this->encuestaPublicada($dueno);

        // Cuatro personas distintas abrieron el enlace
        foreach (['1.1.1.1', '2.2.2.2', '3.3.3.3', '4.4.4.4'] as $ip) {
            SurveyView::create([
                'survey_id' => $survey->id,
                'ip_hash' => hash('sha256', $ip),
                'viewed_at' => now(),
            ]);
        }

        // Una respondio
        \App\Models\Response::create([
            'survey_id' => $survey->id,
            'ip_hash' => hash('sha256', '1.1.1.1'),
            'completed_at' => now(),
        ]);

        $texto = preg_replace(
            '/\s+/u',
            ' ',
            strip_tags($this->actingAs($dueno)
                ->get(route('results.show', $survey))
                ->assertOk()
                ->getContent())
        );

        $this->assertStringContainsString('Aperturas', $texto);
        $this->assertStringContainsString('3 sin responder', $texto);
        $this->assertStringContainsString('25% de quienes la abrieron', $texto);
    }

    /**
     * Hay respuestas anteriores a esta cuenta: sin ninguna apertura guardada,
     * el abandono seria negativo y el porcentaje mayor que cien.
     */
    public function test_responses_older_than_the_counter_do_not_break_the_maths(): void
    {
        $dueno = User::factory()->create();
        $survey = $this->encuestaPublicada($dueno);

        \App\Models\Response::create([
            'survey_id' => $survey->id,
            'ip_hash' => hash('sha256', '9.9.9.9'),
            'completed_at' => now(),
        ]);

        $texto = strip_tags($this->actingAs($dueno)
            ->get(route('results.show', $survey))
            ->assertOk()
            ->getContent());

        $this->assertStringNotContainsString('-1 sin responder', $texto);

        // Sin aperturas registradas no hay porcentaje que calcular: la celda
        // se queda sin pie en vez de decir "100%" sobre una division por cero.
        $this->assertStringNotContainsString('de quienes la abrieron', $texto);

        // Y no dice "0 aperturas" al lado de "1 respuesta", que se leeria
        // como un contador roto en vez de como la falta de dato que es.
        $this->assertStringContainsString('se cuentan desde hoy', preg_replace('/\s+/u', ' ', $texto));
    }

    /** Una encuesta sin nada todavia si puede decir cero: es cierto. */
    public function test_a_survey_with_nothing_yet_shows_a_real_zero(): void
    {
        $dueno = User::factory()->create();
        $survey = $this->encuestaPublicada($dueno);

        $texto = preg_replace('/\s+/u', ' ', strip_tags($this->actingAs($dueno)
            ->get(route('results.show', $survey))
            ->assertOk()
            ->getContent()));

        $this->assertStringNotContainsString('se cuentan desde hoy', $texto);
    }
}
