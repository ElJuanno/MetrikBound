<?php

namespace Tests\Feature;

use App\Models\Answer;
use App\Models\Response;
use App\Models\Survey;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Corregir a mano deja de ser impracticable.
 *
 * La correccion existia respuesta por respuesta, dentro de la pagina de
 * resultados, que muestra como mucho 200 respuestas abiertas por pregunta. A
 * partir de la 201 no habia ninguna pantalla desde la que poner una nota: la
 * funcion estaba, la encuesta con volumen no.
 */
class CorreccionEnBloqueTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Un examen con una pregunta de opcion (3 pts, con clave) y una de texto
     * largo (5 pts, sin clave). La segunda es la que solo puede corregir una
     * persona.
     */
    private function examen(User $autor): Survey
    {
        return Survey::create([
            'user_id' => $autor->id,
            'title' => 'Examen de geografía',
            'status' => 'published',
            'response_mode' => 'anonymous',
            'allow_multiple_responses' => true,
            'is_public' => true,
            'visibility' => 'public',
            'builder_state' => ['v' => 2, 'page' => null, 'blocks' => [
                ['id' => 'q1', 'kind' => 'q_radio', 'x' => 0, 'y' => 0, 'w' => 600, 'h' => 200,
                    'props' => ['html' => '¿Cuál es la capital de Francia?',
                        'options' => ['Madrid', 'París'], 'points' => 3, 'correct' => 'París', 'page' => 0]],
                ['id' => 'q2', 'kind' => 'q_textarea', 'x' => 0, 'y' => 260, 'w' => 600, 'h' => 200,
                    'props' => ['html' => 'Explica por qué el Nilo fue decisivo para Egipto.',
                        'points' => 5, 'page' => 0]],
            ]],
        ]);
    }

    /**
     * Entregas ya corregidas por el servidor: la de opcion acertada (3) y la
     * de texto sin mirar (0 y sin fecha de revision).
     *
     * Se insertan directas porque lo que se prueba es la pantalla de
     * correccion con volumen, no el camino de envio.
     */
    private function llenar(Survey $survey, int $cuantas, float $maxScore = 8): void
    {
        $ahora = now();
        $entregas = [];

        for ($i = 1; $i <= $cuantas; $i++) {
            $entregas[] = [
                'survey_id' => $survey->id,
                'ip_hash' => hash('sha256', 'ip-'.$i),
                'completed_at' => $ahora,
                'score' => 3,
                'max_score' => $maxScore,
                'created_at' => $ahora,
                'updated_at' => $ahora,
            ];
        }

        Response::insert($entregas);

        $ids = Response::where('survey_id', $survey->id)->orderBy('id')->pluck('id');
        $respuestas = [];

        foreach ($ids as $n => $id) {
            $respuestas[] = [
                'response_id' => $id, 'block_id' => 'q1', 'block_index' => 0,
                'value' => 'París', 'awarded_points' => 3,
                'created_at' => $ahora, 'updated_at' => $ahora,
            ];
            $respuestas[] = [
                'response_id' => $id, 'block_id' => 'q2', 'block_index' => 1,
                'value' => 'Respuesta número '.($n + 1), 'awarded_points' => 0,
                'created_at' => $ahora, 'updated_at' => $ahora,
            ];
        }

        Answer::insert($respuestas);
    }

    private function deTexto(int $salto = 0): Answer
    {
        return Answer::where('block_id', 'q2')->orderBy('id')->skip($salto)->firstOrFail();
    }

    /**
     * La respuesta 201 existe, se ve y se puede puntuar.
     *
     * Es el caso que no tenia solucion: resultados corta la muestra de
     * respuestas abiertas en 200, asi que la 201 no aparecia en ninguna
     * pantalla y su nota no se podia tocar desde el producto.
     */
    public function test_the_two_hundred_and_first_answer_can_be_graded(): void
    {
        $autor = User::factory()->create();
        $survey = $this->examen($autor);
        $this->llenar($survey, 250);

        // Sigue sin verse en resultados: por eso existe la pantalla nueva.
        $this->actingAs($autor)
            ->get(route('results.show', $survey))
            ->assertOk()
            ->assertDontSee('Respuesta número 201');

        $doscientosUno = $this->deTexto(200);

        $this->actingAs($autor)
            ->get(route('results.corregir', ['survey' => $survey, 'pregunta' => 'q2', 'page' => 5]))
            ->assertOk()
            ->assertSee('Respuesta número 201');

        $this->actingAs($autor)
            ->put(route('results.corregir.guardar', $survey), [
                'pregunta' => 'q2',
                'page' => 5,
                'notas' => [$doscientosUno->id => 4],
            ])
            ->assertRedirect(route('results.corregir', [
                'survey' => $survey->id, 'pregunta' => 'q2', 'page' => 5,
            ]));

        $this->assertSame(4.0, (float) $doscientosUno->fresh()->awarded_points);
        $this->assertSame(7.0, (float) $doscientosUno->response->fresh()->score);
    }

    /** Y la paginacion cubre las 250: ninguna se queda fuera de todas las páginas. */
    public function test_every_answer_lands_on_some_page(): void
    {
        $autor = User::factory()->create();
        $survey = $this->examen($autor);
        $this->llenar($survey, 250);

        $vistas = 0;

        for ($pagina = 1; $pagina <= 5; $pagina++) {
            $html = $this->actingAs($autor)
                ->get(route('results.corregir', ['survey' => $survey, 'pregunta' => 'q2', 'page' => $pagina]))
                ->assertOk()
                ->getContent();

            $vistas += substr_count($html, 'Respuesta número ');
        }

        $this->assertSame(250, $vistas, 'Alguna respuesta no aparece en ninguna página');
    }

    /**
     * Un lote de 50 guarda las 50 y recalcula las notas una sola vez.
     *
     * Una sentencia por fila corregida hacia que el coste creciera con lo que
     * se corrigiera de golpe, que es justo lo que esta pantalla existe para
     * permitir.
     */
    public function test_a_batch_of_fifty_updates_all_of_them_and_recalculates_once(): void
    {
        $autor = User::factory()->create();
        $survey = $this->examen($autor);
        $this->llenar($survey, 60);

        $ids = Answer::where('block_id', 'q2')->orderBy('id')->limit(50)->pluck('id');

        $notas = [];

        foreach ($ids as $id) {
            $notas[$id] = 5;
        }

        $sentencias = [];
        DB::listen(function ($consulta) use (&$sentencias) {
            $sentencias[] = $consulta->sql;
        });

        $this->actingAs($autor)
            ->put(route('results.corregir.guardar', $survey), [
                'pregunta' => 'q2', 'page' => 1, 'notas' => $notas,
            ])
            ->assertRedirect();

        $this->assertSame(50, Answer::whereIn('id', $ids)->where('awarded_points', 5)->count());

        $recalculos = 0;

        foreach ($sentencias as $sql) {
            if (stripos($sql, 'update responses') !== false || stripos($sql, 'update `responses`') !== false) {
                $recalculos++;
            }
        }

        $this->assertSame(1, $recalculos, 'Las notas se recalculan una vez por lote, no una por respuesta');

        // Y quedan bien: 3 de la de opción + 5 dados a mano
        $tocadas = Answer::whereIn('id', $ids)->pluck('response_id');
        $this->assertSame(50, Response::whereIn('id', $tocadas)->where('score', 8)->count());

        // Las que no entraron en el lote no se movieron
        $this->assertSame(10, Response::where('survey_id', $survey->id)->where('score', 3)->count());
    }

    /**
     * Corregida con 0 y todavia sin mirar dejan de ser la misma fila.
     *
     * Sin graded_at las dos son awarded_points = 0, y no habia forma de saber
     * que quedaba por revisar.
     */
    public function test_graded_at_tells_pending_apart_from_a_real_zero(): void
    {
        $autor = User::factory()->create();
        $survey = $this->examen($autor);
        $this->llenar($survey, 3);

        $primera = $this->deTexto();

        $this->assertNull(
            DB::table('answers')->where('id', $primera->id)->value('graded_at'),
            'Una respuesta que solo vio la corrección del servidor no está revisada'
        );

        $this->actingAs($autor)
            ->get(route('results.show', $survey))
            ->assertOk()
            ->assertSee('Corregir a mano · 3 sin revisar');

        // Se le da un 0 a mano: sigue valiendo 0, pero ya la miró alguien
        $this->actingAs($autor)
            ->put(route('results.corregir.guardar', $survey), [
                'pregunta' => 'q2', 'page' => 1, 'notas' => [$primera->id => 0],
            ])
            ->assertRedirect();

        $guardada = DB::table('answers')->where('id', $primera->id)->first();

        $this->assertNotNull($guardada->graded_at, 'Guardar un 0 también es haberla revisado');
        $this->assertSame(0.0, (float) $guardada->awarded_points);

        $this->actingAs($autor)
            ->get(route('results.show', $survey))
            ->assertOk()
            ->assertSee('Corregir a mano · 2 sin revisar');
    }

    /** Lo que falta por revisar se dice en la tabla de personas, en puntos. */
    public function test_the_table_says_how_many_points_are_still_unreviewed(): void
    {
        $autor = User::factory()->create();
        $survey = $this->examen($autor);
        $this->llenar($survey, 2);

        $texto = preg_replace('/\s+/u', ' ', strip_tags(
            $this->actingAs($autor)->get(route('results.show', $survey))->assertOk()->getContent()
        ));

        $this->assertStringContainsString('quedan 5 puntos por revisar', $texto);
    }

    /**
     * La nota es la suma, y el maximo se repara: nunca al reves.
     *
     * Las entregas anteriores a que el texto libre puntuado entrara en el
     * maximo guardaron un max_score que no lo contaba. Recortar la nota a ese
     * maximo viejo producia notas FALSAS, no truncadas: dejaba la suma justo
     * en el tope y la pintaba como 100% y aprobada para alguien que habia
     * fallado otra pregunta. Y rompia el invariante que sostiene toda la
     * correccion — la nota de una persona ES la suma de sus awarded_points,
     * sin una segunda fuente que reconciliar.
     *
     * El dato viejo era el maximo, asi que es el maximo el que sube.
     */
    public function test_the_score_is_the_sum_and_the_stale_maximum_is_repaired(): void
    {
        $autor = User::factory()->create();
        $survey = $this->examen($autor);

        // max_score de 5: se calculó cuando el texto libre no contaba
        $this->llenar($survey, 1, maxScore: 5);

        $texto = $this->deTexto();

        $this->actingAs($autor)
            ->put(route('results.corregir.guardar', $survey), [
                'pregunta' => 'q2', 'page' => 1, 'notas' => [$texto->id => 5],
            ])
            ->assertRedirect();

        $entrega = $texto->response->fresh();

        // 3 del radio acertado + 5 del texto calificado a mano
        $this->assertSame(8.0, (float) $entrega->score);

        // El maximo sube hasta la suma en vez de recortarla: asi no queda un
        // 8/5, que no significa nada, ni un 5/5 que miente.
        $this->assertSame(8.0, (float) $entrega->max_score);
        $this->assertLessThanOrEqual((float) $entrega->max_score, (float) $entrega->score);
    }

    /** Y con el maximo bien calculado, la nota maxima a mano da justo el maximo. */
    public function test_full_marks_by_hand_land_exactly_on_the_maximum(): void
    {
        $autor = User::factory()->create();
        $survey = $this->examen($autor);
        $this->llenar($survey, 1);

        $texto = $this->deTexto();

        $this->actingAs($autor)
            ->put(route('results.corregir.guardar', $survey), [
                'pregunta' => 'q2', 'page' => 1, 'notas' => [$texto->id => 5],
            ])
            ->assertRedirect();

        $entrega = $texto->response->fresh();

        $this->assertSame(8.0, (float) $entrega->score);
        $this->assertSame(8.0, (float) $entrega->max_score);
    }

    /** Mas puntos de los que vale la pregunta no se guardan. */
    public function test_you_cannot_award_more_than_the_question_is_worth(): void
    {
        $autor = User::factory()->create();
        $survey = $this->examen($autor);
        $this->llenar($survey, 2);

        $primera = $this->deTexto();
        $segunda = $this->deTexto(1);

        $this->actingAs($autor)
            ->put(route('results.corregir.guardar', $survey), [
                'pregunta' => 'q2', 'page' => 1,
                'notas' => [$primera->id => 2, $segunda->id => 99],
            ])
            ->assertSessionHasErrors('notas.'.$segunda->id);

        // Ninguna de las dos: guardar la mitad diría que se guardó todo
        $this->assertSame(0.0, (float) $primera->fresh()->awarded_points);
        $this->assertSame(0.0, (float) $segunda->fresh()->awarded_points);
    }

    /** Corregir es escribir: solo el dueño. */
    public function test_only_the_owner_can_grade_in_batch(): void
    {
        $autor = User::factory()->create();
        $survey = $this->examen($autor);
        $this->llenar($survey, 1);

        $extrano = User::factory()->create();

        $this->actingAs($extrano)
            ->get(route('results.corregir', $survey))
            ->assertForbidden();

        $this->actingAs($extrano)
            ->put(route('results.corregir.guardar', $survey), [
                'pregunta' => 'q2', 'page' => 1, 'notas' => [$this->deTexto()->id => 5],
            ])
            ->assertForbidden();
    }

    /**
     * Con el id de una respuesta ajena no se tocan notas de otra encuesta,
     * aunque quien lo intente sea dueno de la suya.
     */
    public function test_you_cannot_grade_answers_from_another_survey(): void
    {
        $autor = User::factory()->create();
        $survey = $this->examen($autor);
        $this->llenar($survey, 1);
        $ajena = $this->deTexto();

        $otro = User::factory()->create();
        $suya = $this->examen($otro);

        $this->actingAs($otro)
            ->put(route('results.corregir.guardar', $suya), [
                'pregunta' => 'q2', 'page' => 1, 'notas' => [$ajena->id => 5],
            ])
            ->assertNotFound();

        $this->assertSame(0.0, (float) $ajena->fresh()->awarded_points);
    }

    /**
     * En un examen anonimo tambien se ve la nota de cada entrega.
     *
     * La tabla de personas solo se dibujaba con respuestas registradas, asi
     * que en un examen anonimo el autor veia el promedio del grupo y de nadie
     * en particular.
     */
    public function test_an_anonymous_exam_still_shows_every_mark(): void
    {
        $autor = User::factory()->create();
        $survey = $this->examen($autor);
        $this->llenar($survey, 2);

        $primera = Response::where('survey_id', $survey->id)->orderBy('id')->firstOrFail();

        $this->actingAs($autor)
            ->get(route('results.show', $survey))
            ->assertOk()
            ->assertSee('Anónimo #'.$primera->id);
    }

    /** El CSV lleva las columnas de nota solo cuando la encuesta es examen. */
    public function test_the_csv_carries_the_marks_only_on_exams(): void
    {
        $autor = User::factory()->create();
        $survey = $this->examen($autor);
        $this->llenar($survey, 1);

        $texto = $this->deTexto();

        $this->actingAs($autor)->put(route('results.corregir.guardar', $survey), [
            'pregunta' => 'q2', 'page' => 1, 'notas' => [$texto->id => 5],
        ])->assertRedirect();

        $csv = $this->csv($survey, $autor);

        $this->assertStringContainsString('Nota;Máximo;%;Aprobado', $csv);
        // 8 de 8: aprobado, con la nota que se puso a mano ya dentro
        $this->assertStringContainsString(';8;8;100;Sí;', $csv);

        // La misma encuesta sin puntos no es un examen y no arrastra columnas
        // que estarian siempre vacias.
        $sinPuntos = $survey->builder_state;
        unset($sinPuntos['blocks'][0]['props']['points'], $sinPuntos['blocks'][0]['props']['correct']);
        unset($sinPuntos['blocks'][1]['props']['points']);
        $survey->update(['builder_state' => $sinPuntos]);

        $csvNormal = $this->csv($survey->fresh(), $autor);

        $this->assertStringNotContainsString('Aprobado', $csvNormal);
        $this->assertStringNotContainsString('Máximo', $csvNormal);
    }

    private function csv(Survey $survey, User $autor): string
    {
        $r = $this->actingAs($autor)->get(route('results.export', $survey));
        $r->assertOk();

        ob_start();
        $r->baseResponse->sendContent();

        return ob_get_clean();
    }
}
