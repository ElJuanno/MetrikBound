<?php

namespace Tests\Feature;

use App\Models\Survey;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * El panel de Compartir del builder entrega un enlace publico.
 *
 * Para el dueno ese enlace funciona siempre, porque ?mode= saltea el chequeo
 * de estado. Para cualquier otra persona, no: si la encuesta esta en borrador
 * el enlace no abre nada. El dueno lo prueba, le funciona, lo reparte, y
 * recien ahi se entera.
 */
class CompartirBorradorTest extends TestCase
{
    use RefreshDatabase;

    private function borrador(): Survey
    {
        return Survey::create([
            'user_id' => User::factory()->create()->id,
            'title' => 'Sin publicar',
            'status' => 'draft',
            'response_mode' => 'anonymous',
            'allow_multiple_responses' => true,
            'is_public' => true,
            'visibility' => 'public',
            'builder_state' => ['v' => 2, 'page' => null, 'blocks' => [
                ['id' => 'q0', 'kind' => 'q_text', 'x' => 0, 'y' => 0, 'w' => 300, 'props' => ['html' => 'Hola']],
            ]],
        ]);
    }

    public function test_the_owner_can_open_the_link_of_a_draft(): void
    {
        $encuesta = $this->borrador();

        $this->actingAs($encuesta->user)
            ->get(route('surveys.public.show', $encuesta->share_token).'?mode=anonymous')
            ->assertOk();
    }

    public function test_but_nobody_else_can(): void
    {
        $encuesta = $this->borrador();

        // Este es el enlace que el panel de Compartir pone en el portapapeles
        $this->get(route('surveys.public.show', $encuesta->share_token).'?mode=anonymous')
            ->assertNotFound();
    }

    public function test_the_builder_warns_that_the_link_does_not_work_yet(): void
    {
        $encuesta = $this->borrador();

        $this->actingAs($encuesta->user)
            ->get(route('builder.edit', $encuesta))
            ->assertOk()
            ->assertSee('Todavía es un borrador', false);
    }

    public function test_a_published_survey_gets_no_warning(): void
    {
        $encuesta = $this->borrador();
        $encuesta->update(['status' => 'published']);

        $this->actingAs($encuesta->user)
            ->get(route('builder.edit', $encuesta))
            ->assertOk()
            ->assertDontSee('Todavía es un borrador', false);
    }
}
