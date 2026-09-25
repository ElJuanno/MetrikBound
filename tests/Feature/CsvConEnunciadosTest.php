<?php

namespace Tests\Feature;

use App\Models\Response;
use App\Models\Survey;
use App\Models\User;
use App\Support\ResponseCsvExporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Las columnas del CSV dicen que pregunta son.
 *
 * Las plantillas ponen el enunciado en el number_heading y dejan la pregunta
 * con html vacio. El exportador leia html ?? label ?? 'Pregunta', y como "??"
 * solo atrapa null, una encuesta hecha con plantilla se descargaba con SEIS
 * columnas llamadas "Pregunta": el archivo se abre en una hoja de calculo
 * justo para leer las columnas, y no habia forma de saber cual era cual.
 *
 * Es el mismo fallo que se arreglo en la vista publica; al exportador no
 * habia llegado, y salio al descargar el CSV de una encuesta de verdad.
 */
class CsvConEnunciadosTest extends TestCase
{
    use RefreshDatabase;

    private function encuestaDePlantilla(User $dueno): Survey
    {
        return Survey::create([
            'user_id' => $dueno->id,
            'title' => 'Satisfacción',
            'status' => 'published',
            'share_token' => (string) Str::uuid(),
            'builder_state' => ['v' => 2, 'page' => [], 'blocks' => [
                ['id' => 'h1', 'kind' => 'number_heading', 'props' => ['html' => '¿Cómo calificarías la atención?']],
                ['id' => 'q1', 'kind' => 'q_radio', 'props' => ['html' => '', 'options' => ['Bien', 'Mal']]],
                ['id' => 'h2', 'kind' => 'number_heading', 'props' => ['html' => '¿Qué deberíamos mejorar?']],
                ['id' => 'q2', 'kind' => 'q_text', 'props' => ['html' => '']],
            ]],
        ]);
    }

    private function cabecera(Survey $survey): string
    {
        Response::create([
            'survey_id' => $survey->id,
            'ip_hash' => hash('sha256', 'x'),
            'completed_at' => now(),
        ]);

        $csv = ResponseCsvExporter::stream($survey);

        ob_start();
        $csv->sendContent();
        $contenido = ob_get_clean();

        return explode("\n", trim($contenido))[0] ?? '';
    }

    public function test_the_columns_are_named_after_the_numbered_heading(): void
    {
        $survey = $this->encuestaDePlantilla(User::factory()->create());

        $cabecera = $this->cabecera($survey);

        $this->assertStringContainsString('¿Cómo calificarías la atención?', $cabecera);
        $this->assertStringContainsString('¿Qué deberíamos mejorar?', $cabecera);
    }

    /** Y no queda ni una columna llamada solo "Pregunta". */
    public function test_no_column_is_left_unnamed(): void
    {
        $survey = $this->encuestaDePlantilla(User::factory()->create());

        $this->assertSame(
            0,
            preg_match_all('/(^|;)"?Pregunta"?(;|$)/u', $this->cabecera($survey)),
            'Quedo una columna sin nombre: el CSV no dice de que pregunta es'
        );
    }

    /** Si la pregunta trae su propio texto, manda ella. */
    public function test_a_question_with_its_own_text_keeps_it(): void
    {
        $dueno = User::factory()->create();
        $survey = $this->encuestaDePlantilla($dueno);

        $blocks = $survey->builder_state['blocks'];
        $blocks[1]['props']['html'] = '¿Tu color favorito?';
        $survey->update(['builder_state' => ['v' => 2, 'page' => [], 'blocks' => $blocks]]);

        $cabecera = $this->cabecera($survey->fresh());

        $this->assertStringContainsString('¿Tu color favorito?', $cabecera);
        $this->assertStringNotContainsString('¿Cómo calificarías la atención?', $cabecera);
    }
}
