<?php

namespace Tests\Feature;

use App\Models\Survey;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * La encuesta se puede contestar sin ver la pantalla.
 *
 * Es la pagina que llega a mas gente y la unica que se comparte con
 * desconocidos: quien la abre puede usar lector de pantalla, y no hay forma
 * de pedirle que "mire el asterisco rojo".
 */
class AccesibilidadPublicaTest extends TestCase
{
    use RefreshDatabase;

    private function encuesta(): Survey
    {
        return Survey::create([
            'user_id' => User::factory()->create()->id,
            'title' => 'Encuesta de prueba',
            'status' => 'published',
            'response_mode' => 'anonymous',
            'allow_multiple_responses' => true,
            'is_public' => true,
            'visibility' => 'public',
            'builder_state' => ['v' => 2, 'page' => null, 'blocks' => [
                ['id' => 'q1', 'kind' => 'q_radio', 'x' => 40, 'y' => 40, 'w' => 500,
                    'props' => ['html' => '¿Cuál prefieres?', 'options' => ['Una', 'Otra'],
                        'required' => true, 'page' => 0]],
                ['id' => 'q2', 'kind' => 'q_check', 'x' => 40, 'y' => 300, 'w' => 500,
                    'props' => ['html' => '¿Cuáles aplican?', 'options' => ['A', 'B'], 'page' => 0]],
            ]],
        ]);
    }

    private function html(): string
    {
        return $this->get(route('surveys.public.show', $this->encuesta()->share_token))
            ->assertOk()
            ->getContent();
    }

    /** El titulo de la encuesta tiene que ser un encabezado, no solo un dibujo. */
    public function test_the_survey_title_is_a_real_heading(): void
    {
        $html = $this->html();

        $this->assertMatchesRegularExpression(
            '/<h1[^>]*>\s*Encuesta de prueba\s*<\/h1>/',
            $html,
            'Sin <h1>, un lector de pantalla no anuncia de que encuesta se trata'
        );
    }

    /**
     * Un grupo de opciones se anuncia con su pregunta.
     *
     * Sin esto se leen las opciones sueltas, sin decir a que pregunta
     * pertenecen: con dos preguntas seguidas es imposible saber cual es cual.
     */
    public function test_option_groups_are_named_by_their_question(): void
    {
        $html = $this->html();

        $this->assertStringContainsString('role="radiogroup"', $html);
        $this->assertStringContainsString('role="group"', $html);
        $this->assertMatchesRegularExpression('/aria-labelledby="etq-\d+"/', $html);
        $this->assertMatchesRegularExpression('/id="etq-\d+"/', $html);
    }

    /** Que una pregunta sea obligatoria no puede depender del color. */
    public function test_required_is_announced_not_only_coloured(): void
    {
        $html = $this->html();

        $this->assertStringContainsString('(obligatoria)', $html);
        $this->assertStringContainsString('aria-hidden="true">*', $html,
            'El asterisco decorativo debe ocultarse al lector para no leer "asterisco"');
    }

    /** Y la clase que lo hace posible existe de verdad. */
    public function test_the_visually_hidden_class_is_defined(): void
    {
        $html = $this->html();

        $this->assertStringContainsString('.visualmente-oculto', $html);
        $this->assertStringContainsString('clip: rect(0, 0, 0, 0)', $html);
    }
}
