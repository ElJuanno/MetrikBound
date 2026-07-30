<?php

namespace Tests\Feature;

use App\Http\Controllers\SurveyCierreController;
use App\Models\Survey;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * El mensaje que lee quien acaba de responder.
 *
 * Estaba escrito en el codigo, igual para una encuesta de satisfaccion que
 * para una inscripcion. Es la pantalla que la persona lee con mas atencion —
 * acaba de invertir su tiempo y espera saber que pasa ahora — y se gastaba en
 * un agradecimiento generico.
 */
class MensajeDeCierreTest extends TestCase
{
    use RefreshDatabase;

    private function encuesta(User $dueno): Survey
    {
        return Survey::create([
            'user_id' => $dueno->id,
            'title' => 'Inscripción',
            'status' => 'published',
            'share_token' => (string) Str::uuid(),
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

    private function responder(Survey $survey): void
    {
        $this->post(route('surveys.public.submit', $survey->share_token), [
            'answers' => [0 => 'Ana'],
        ])->assertRedirect();
    }

    public function test_the_default_message_is_shown_when_the_author_writes_nothing(): void
    {
        $survey = $this->encuesta(User::factory()->create());

        $this->responder($survey);

        $this->get(route('surveys.public.show', $survey->share_token))
            ->assertSee(SurveyCierreController::POR_DEFECTO);
    }

    public function test_the_author_message_replaces_the_default(): void
    {
        $dueno = User::factory()->create();
        $survey = $this->encuesta($dueno);

        $this->actingAs($dueno)
            ->put(route('surveys.cierre', $survey), [
                'gracias' => 'Te escribimos en 48 horas al correo que dejaste.',
            ])
            ->assertRedirect();

        $this->responder($survey);

        $respuesta = $this->get(route('surveys.public.show', $survey->share_token));

        $respuesta->assertSee('Te escribimos en 48 horas');
        $respuesta->assertDontSee(SurveyCierreController::POR_DEFECTO);
    }

    /** Vaciar el campo vuelve al texto por defecto, no deja la pantalla muda. */
    public function test_clearing_the_field_restores_the_default(): void
    {
        $dueno = User::factory()->create();
        $survey = $this->encuesta($dueno);

        $this->actingAs($dueno)->put(route('surveys.cierre', $survey), ['gracias' => 'Algo']);
        $this->actingAs($dueno)->put(route('surveys.cierre', $survey), ['gracias' => '   ']);

        $this->assertArrayNotHasKey('gracias', $survey->fresh()->settings_json ?? []);

        $this->responder($survey);

        $this->get(route('surveys.public.show', $survey->share_token))
            ->assertSee(SurveyCierreController::POR_DEFECTO);
    }

    /**
     * Lo escribe el autor y lo lee gente que no lo conoce: pasa por la misma
     * lista blanca que el resto del HTML de la encuesta.
     */
    public function test_the_message_is_sanitised(): void
    {
        $dueno = User::factory()->create();
        $survey = $this->encuesta($dueno);

        $this->actingAs($dueno)->put(route('surveys.cierre', $survey), [
            'gracias' => '<script>alert(1)</script><b>Gracias</b><a href="x" onclick="mal()">ya</a>',
        ]);

        $this->responder($survey);

        $html = $this->get(route('surveys.public.show', $survey->share_token))->getContent();

        // Solo el bloque del mensaje: la pagina publica tiene scripts propios
        // (el ranking arrastrable), asi que mirar el HTML entero no diria nada.
        preg_match('/<div class="alert alert-success">(.*?)<\/div>/s', $html, $m);
        $aviso = $m[1] ?? '';

        $this->assertNotSame('', $aviso, 'No se encontro el mensaje de cierre en la pagina');

        $this->assertStringNotContainsString('<script', $aviso);
        $this->assertStringNotContainsString('alert(1)', $aviso);
        $this->assertStringNotContainsString('onclick', $aviso);
        $this->assertStringContainsString('<b>Gracias</b>', $aviso, 'El formato deberia sobrevivir');
        $this->assertStringContainsString('ya', $aviso, 'El texto del enlace deberia quedarse');
    }

    public function test_only_the_owner_can_change_it(): void
    {
        $survey = $this->encuesta(User::factory()->create());

        $this->actingAs(User::factory()->create())
            ->put(route('surveys.cierre', $survey), ['gracias' => 'Mio ahora'])
            ->assertForbidden();

        $this->assertArrayNotHasKey('gracias', $survey->fresh()->settings_json ?? []);
    }

    public function test_an_overlong_message_is_rejected(): void
    {
        $dueno = User::factory()->create();
        $survey = $this->encuesta($dueno);

        $this->actingAs($dueno)
            ->put(route('surveys.cierre', $survey), [
                'gracias' => str_repeat('a', SurveyCierreController::LARGO_MAXIMO + 1),
            ])
            ->assertSessionHasErrors('gracias');
    }
}
