<?php

namespace Tests\Feature;

use App\Models\Survey;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Una encuesta recien creada no tiene bloques. La vista previa del builder
 * abre igual y muestra una hoja en blanco con un boton de enviar: parece que
 * la vista previa esta rota, cuando lo que falta son preguntas.
 */
class EncuestaVaciaTest extends TestCase
{
    use RefreshDatabase;

    private function vacia(): Survey
    {
        return Survey::create([
            'user_id' => User::factory()->create()->id,
            'title' => 'Recien creada',
            'status' => 'published',
            'response_mode' => 'anonymous',
            'allow_multiple_responses' => true,
            'is_public' => true,
            'visibility' => 'public',
            'builder_state' => ['v' => 2, 'page' => null, 'blocks' => []],
        ]);
    }

    public function test_it_says_there_are_no_questions_yet(): void
    {
        $this->get(route('surveys.public.show', $this->vacia()->share_token))
            ->assertOk()
            ->assertSee('Esta encuesta todavía no tiene preguntas', false);
    }

    public function test_and_does_not_offer_to_submit_nothing(): void
    {
        $this->get(route('surveys.public.show', $this->vacia()->share_token))
            ->assertOk()
            ->assertDontSee('Enviar respuestas', false);
    }

    public function test_with_questions_it_behaves_normally(): void
    {
        $encuesta = $this->vacia();
        $encuesta->update(['builder_state' => ['v' => 2, 'page' => null, 'blocks' => [
            ['id' => 'q0', 'kind' => 'q_text', 'x' => 0, 'y' => 0, 'w' => 300, 'props' => ['html' => '¿Que opinas?']],
        ]]]);

        $this->get(route('surveys.public.show', $encuesta->share_token))
            ->assertOk()
            ->assertSee('¿Que opinas?', false)
            ->assertDontSee('todavía no tiene preguntas', false);
    }
}
