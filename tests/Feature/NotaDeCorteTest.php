<?php

namespace Tests\Feature;

use App\Models\Response;
use App\Models\Survey;
use App\Models\User;
use App\Support\QuizGrader;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Una sola nota de corte, y la elige el autor.
 *
 * Habia dos numeros distintos escritos a mano: la pantalla de quien responde
 * decia "Aprobado" desde 50 y el recuento del dueno contaba aprobados desde
 * 60. Con un 55 la misma entrega estaba aprobada para quien la hizo y
 * suspensa para quien la corrige, y nadie habia elegido ninguno de los dos.
 */
class NotaDeCorteTest extends TestCase
{
    use RefreshDatabase;

    private function examen(User $dueno): Survey
    {
        return Survey::create([
            'user_id' => $dueno->id,
            'title' => 'Examen',
            'status' => 'published',
            'share_token' => (string) Str::uuid(),
            'builder_state' => [
                'v' => 2,
                'page' => [],
                'blocks' => [[
                    'id' => 'b1',
                    'kind' => 'q_yesno',
                    'x' => 0, 'y' => 0, 'w' => 600, 'h' => 90,
                    'props' => ['html' => '¿Verdadero?', 'points' => 10, 'correct' => 'Sí'],
                ]],
            ],
        ]);
    }

    /** El corte por defecto es uno solo, no dos segun quien mire. */
    public function test_both_halves_agree_on_who_passed(): void
    {
        $dueno = User::factory()->create();
        $survey = $this->examen($dueno);

        // 55%: justo entre los dos numeros que habia antes
        Response::create([
            'survey_id' => $survey->id,
            'ip_hash' => hash('sha256', '1.1.1.1'),
            'score' => 5.5,
            'max_score' => 10,
            'completed_at' => now(),
        ]);

        $porcentaje = QuizGrader::percentage(5.5, 10);
        $this->assertSame(55, $porcentaje);

        $apruebaSegunElGrader = QuizGrader::aprueba($porcentaje, $survey->settings_json);

        $texto = preg_replace('/\s+/u', ' ', strip_tags($this->actingAs($dueno)
            ->get(route('results.show', $survey))
            ->assertOk()
            ->getContent()));

        // Con el corte por defecto (60) un 55 no aprueba, y resultados tiene
        // que contar lo mismo que dice el grader.
        $this->assertFalse($apruebaSegunElGrader);
        $this->assertStringContainsString('0/1', $texto, 'Resultados no cuenta lo mismo que el grader');
        $this->assertStringContainsString('Con 60% o más', $texto);
    }

    public function test_the_author_can_move_the_pass_mark(): void
    {
        $dueno = User::factory()->create();
        $survey = $this->examen($dueno);

        Response::create([
            'survey_id' => $survey->id,
            'ip_hash' => hash('sha256', '1.1.1.1'),
            'score' => 5.5,
            'max_score' => 10,
            'completed_at' => now(),
        ]);

        $this->actingAs($dueno)->put(route('surveys.quizSettings', $survey), [
            'show_score' => 1,
            'show_answers' => 0,
            'pass_mark' => 50,
        ])->assertRedirect();

        $this->assertSame(50, QuizGrader::passMark($survey->fresh()->settings_json));

        $texto = preg_replace('/\s+/u', ' ', strip_tags($this->actingAs($dueno)
            ->get(route('results.show', $survey))
            ->assertOk()
            ->getContent()));

        // El mismo 55 ahora si aprueba, y la etiqueta lo dice
        $this->assertStringContainsString('1/1', $texto);
        $this->assertStringContainsString('Con 50% o más', $texto);
    }

    /**
     * Quien responde tiene que leer el mismo corte. Sin el, un 65 no dice si
     * aprobo o no.
     */
    public function test_the_respondent_is_told_the_pass_mark(): void
    {
        $dueno = User::factory()->create();
        $survey = $this->examen($dueno);

        $this->actingAs($dueno)->put(route('surveys.quizSettings', $survey), [
            'show_score' => 1, 'show_answers' => 0, 'pass_mark' => 70,
        ]);

        $this->post(route('surveys.public.submit', $survey->share_token), [
            'answers' => [0 => 'Sí'],
        ])->assertRedirect();

        $texto = preg_replace('/\s+/u', ' ', strip_tags(
            $this->get(route('surveys.public.show', $survey->share_token))->getContent()
        ));

        $this->assertStringContainsString('se aprueba con 70%', $texto);
    }

    /** Valores que dejarian el examen sin sentido no se guardan. */
    public function test_a_pass_mark_outside_the_range_is_rejected(): void
    {
        $dueno = User::factory()->create();
        $survey = $this->examen($dueno);

        foreach ([0, 101, -5] as $malo) {
            $this->actingAs($dueno)
                ->put(route('surveys.quizSettings', $survey), [
                    'show_score' => 1, 'show_answers' => 0, 'pass_mark' => $malo,
                ])
                ->assertSessionHasErrors('pass_mark');
        }

        $this->assertSame(
            QuizGrader::APROBADO_POR_DEFECTO,
            QuizGrader::passMark($survey->fresh()->settings_json)
        );
    }

    /** Un valor corrupto guardado a mano no puede romper la pagina. */
    public function test_a_corrupt_stored_value_falls_back_to_the_default(): void
    {
        foreach ([null, 'abc', '', []] as $basura) {
            $this->assertSame(
                QuizGrader::APROBADO_POR_DEFECTO,
                QuizGrader::passMark(['quiz' => ['passMark' => $basura]])
            );
        }

        // Y uno fuera de rango se acota en vez de propagarse
        $this->assertSame(100, QuizGrader::passMark(['quiz' => ['passMark' => 500]]));
        $this->assertSame(1, QuizGrader::passMark(['quiz' => ['passMark' => -3]]));
    }

    /**
     * Guardia contra la vuelta del numero escrito a mano: ni la vista publica
     * ni resultados pueden volver a decidir por su cuenta quien aprueba.
     */
    public function test_no_view_hardcodes_a_pass_threshold(): void
    {
        $publica = file_get_contents(resource_path('views/surveys/public/show.blade.php'));
        $resultados = file_get_contents(resource_path('views/results/show.blade.php'));
        $controlador = file_get_contents(app_path('Http/Controllers/ResultsController.php'));

        $this->assertStringNotContainsString("percentage'] >= 50", $publica);
        $this->assertStringNotContainsString('Con 60% o más', $resultados);
        $this->assertStringNotContainsString('score / max_score >= 0.6', $controlador);

        $this->assertStringContainsString('QuizGrader::aprueba', $publica);
        $this->assertStringContainsString('QuizGrader::passMark', $controlador);

        // Buscar cadenas exactas no bastaba: se escapo un tercer umbral,
        // "$pct >= 60", en la tabla de personas. Ahora se busca la forma, no
        // el texto — cualquier comparacion contra 50/60/0.5/0.6 que no pase
        // por QuizGrader en la misma linea.
        foreach (['surveys/public/show.blade.php', 'results/show.blade.php'] as $vista) {
            $lineas = file(resource_path('views/'.$vista));

            $sueltos = [];

            foreach ($lineas as $n => $linea) {
                if (preg_match('/>=\s*(50|60|0\.5|0\.6)\b/', $linea)
                    && ! str_contains($linea, 'QuizGrader::')) {
                    $sueltos[] = $vista.':'.($n + 1).' → '.trim($linea);
                }
            }

            $this->assertSame(
                [],
                $sueltos,
                "Umbral de aprobado escrito a mano:\n  ".implode("\n  ", $sueltos)
            );
        }
    }
}
