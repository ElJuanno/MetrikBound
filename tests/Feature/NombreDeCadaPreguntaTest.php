<?php

namespace Tests\Feature;

use App\Models\Survey;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Toda pregunta tiene nombre accesible, venga de plantilla o del editor.
 *
 * Solo los grupos de opcion unica y multiple estaban nombrados, y solo cuando
 * la pregunta no traia texto propio. Una pregunta creada en el editor —el caso
 * por defecto— dejaba sin nombre la lista, la fecha, las estrellas, la escala,
 * el texto: un lector de pantalla llegaba al control sin saber que se
 * preguntaba.
 */
class NombreDeCadaPreguntaTest extends TestCase
{
    use RefreshDatabase;

    private const TIPOS = ['q_select', 'q_date', 'q_stars', 'q_scale', 'q_numeric', 'q_yesno', 'q_text', 'q_textarea', 'q_radio', 'q_check'];

    public function test_every_question_with_its_own_text_names_its_group(): void
    {
        $bloques = [];
        foreach (self::TIPOS as $i => $kind) {
            $bloques[] = ['id' => "b{$i}", 'kind' => $kind, 'x' => 0, 'y' => $i * 140, 'w' => 600,
                'props' => ['html' => "¿Pregunta de {$kind}?", 'options' => ['Uno', 'Dos'], 'min' => 1, 'max' => 5, 'stars' => 5]];
        }

        $survey = Survey::create([
            'user_id' => User::factory()->create()->id,
            'title' => 'Tipos', 'status' => 'published', 'share_token' => (string) Str::uuid(),
            'builder_state' => ['v' => 2, 'page' => [], 'blocks' => $bloques],
        ]);

        $html = $this->get(route('surveys.public.show', $survey->share_token))->assertOk()->getContent();

        foreach (self::TIPOS as $i => $kind) {
            $this->assertMatchesRegularExpression(
                '/data-question="'.$i.'" role="group" aria-labelledby="etq-'.$i.'"/',
                $html,
                "La pregunta {$kind} no nombra su grupo"
            );

            $this->assertMatchesRegularExpression(
                '/<label class="q-label" id="etq-'.$i.'"/',
                $html,
                "La etiqueta de {$kind} no tiene id al que apuntar"
            );
        }
    }
}
