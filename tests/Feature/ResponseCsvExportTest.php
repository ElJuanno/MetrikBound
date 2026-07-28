<?php

namespace Tests\Feature;

use App\Models\Answer;
use App\Models\Response;
use App\Models\Survey;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ResponseCsvExportTest extends TestCase
{
    use RefreshDatabase;

    private function surveyConRespuesta(User $owner): Survey
    {
        $survey = Survey::create([
            'user_id' => $owner->id,
            'title' => 'Encuesta exportable',
            'status' => 'published',
            'response_mode' => 'anonymous',
            'allow_multiple_responses' => true,
            'is_public' => true,
            'visibility' => 'public',
            'builder_state' => ['v' => 2, 'page' => null, 'blocks' => [
                ['id' => 'q0', 'kind' => 'q_text', 'x' => 0, 'y' => 0, 'w' => 300,
                    'props' => ['html' => '¿Qué mejorarías?']],
                ['id' => 'q1', 'kind' => 'q_check', 'x' => 0, 'y' => 80, 'w' => 300,
                    'props' => ['html' => 'Temas', 'options' => ['Precio', 'Calidad']]],
                ['id' => 'q2', 'kind' => 'q_matrix', 'x' => 0, 'y' => 160, 'w' => 300,
                    'props' => ['html' => 'Valorá', 'options' => ['Malo', 'Bueno'], 'rows' => ['Atención', 'Precio']]],
            ]],
        ]);

        $response = Response::create([
            'survey_id' => $survey->id,
            'ip_hash' => str_repeat('a', 64),
            'completed_at' => now(),
        ]);

        foreach ([
            ['q0', 'Los tiempos de espera'],
            ['q1', '["Precio","Calidad"]'],
            ['q2', '["Bueno","Malo"]'],
        ] as [$blockId, $valor]) {
            Answer::create(['response_id' => $response->id, 'block_id' => $blockId, 'value' => $valor]);
        }

        return $survey;
    }

    private function csv(Survey $survey, User $owner): string
    {
        $r = $this->actingAs($owner)->get(route('results.export', $survey));
        $r->assertOk();

        ob_start();
        $r->baseResponse->sendContent();

        return ob_get_clean();
    }

    public function test_a_stranger_cannot_download_the_responses(): void
    {
        $owner = User::factory()->create();
        $survey = $this->surveyConRespuesta($owner);

        $this->actingAs(User::factory()->create())
            ->get(route('results.export', $survey))
            ->assertForbidden();
    }

    public function test_the_csv_has_a_column_per_question(): void
    {
        $owner = User::factory()->create();
        $csv = $this->csv($this->surveyConRespuesta($owner), $owner);

        // Matriz abierta en una columna por fila, no un JSON en una celda
        $this->assertStringContainsString('¿Qué mejorarías?', $csv);
        $this->assertStringContainsString('Valorá — Atención', $csv);
        $this->assertStringContainsString('Valorá — Precio', $csv);
    }

    public function test_the_values_are_readable_in_a_spreadsheet(): void
    {
        $owner = User::factory()->create();
        $csv = $this->csv($this->surveyConRespuesta($owner), $owner);

        $this->assertStringContainsString('Los tiempos de espera', $csv);
        // Casillas legibles, no ["Precio","Calidad"]
        $this->assertStringContainsString('Precio | Calidad', $csv);
        $this->assertStringNotContainsString('["Precio"', $csv);
    }

    public function test_it_starts_with_the_bom_so_excel_reads_the_accents(): void
    {
        $owner = User::factory()->create();
        $csv = $this->csv($this->surveyConRespuesta($owner), $owner);

        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
    }
}
