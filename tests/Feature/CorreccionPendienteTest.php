<?php

namespace Tests\Feature;

use App\Http\Controllers\GradingController;
use App\Models\Answer;
use App\Models\Response;
use App\Models\Survey;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Lo que la correccion automatica dio por malo tambien esta pendiente.
 *
 * Medido en el examen de geografia real: «¿Qué río pasa por Egipto?», texto
 * libre, clave «Nilo», 3 puntos. El automatico acerto «Nilo», «NILO» y «nilo»
 * y dejo con 0 a «el Nilo» y a «río Nilo», que son correctas. Como solo
 * contaban como pendientes las preguntas SIN clave, el aviso de resultados
 * decia 0 sin revisar y nada llevaba al autor a mirarlas.
 *
 * La regla ahora: una respuesta de texto libre puntuada esta resuelta si
 * coincidio con la clave o si una persona la califico. Todo lo demas esta
 * pendiente.
 */
class CorreccionPendienteTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Mismo corte que el examen real: el enunciado va en el encabezado
     * numerado y la pregunta deja su html vacio, como hacen las plantillas.
     */
    private function examen(User $autor, string $clave = 'Nilo'): Survey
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
                    'props' => ['html' => '¿Capital de Francia?', 'options' => ['Madrid', 'París'],
                        'points' => 9, 'correct' => 'París', 'page' => 0]],
                ['id' => 'h2', 'kind' => 'number_heading', 'x' => 0, 'y' => 220, 'w' => 600, 'h' => 76,
                    'props' => ['html' => '¿Qué río pasa por Egipto?', 'page' => 0]],
                ['id' => 'q2', 'kind' => 'q_text', 'x' => 0, 'y' => 300, 'w' => 600, 'h' => 120,
                    'props' => ['html' => '', 'points' => 3, 'correct' => $clave, 'page' => 0]],
            ]],
        ]);
    }

    /** Entrega por el camino real: la correccion automatica pone los puntos. */
    private function responder(Survey $survey, ?string $texto): Answer
    {
        $this->post(route('surveys.public.submit', $survey->share_token), [
            'answers' => [0 => 'París', 2 => $texto],
        ])->assertRedirect();

        $entrega = Response::latest('id')->firstOrFail();

        return Answer::where('response_id', $entrega->id)->where('block_id', 'q2')->firstOrFail();
    }

    private function bloques(Survey $survey): array
    {
        return $survey->fresh()->builder_state['blocks'];
    }

    public function test_el_nilo_and_rio_nilo_are_pending_and_nilo_in_capitals_is_not(): void
    {
        $autor = User::factory()->create();
        $survey = $this->examen($autor);

        $nilo = $this->responder($survey, 'Nilo');
        $mayusculas = $this->responder($survey, 'NILO');
        $elNilo = $this->responder($survey, 'el Nilo');
        $rioNilo = $this->responder($survey, 'río Nilo');

        // Lo que hizo la automatica, igual que en los datos reales
        $this->assertSame(3.0, (float) $nilo->awarded_points);
        $this->assertSame(3.0, (float) $mayusculas->awarded_points);
        $this->assertSame(0.0, (float) $elNilo->awarded_points);
        $this->assertSame(0.0, (float) $rioNilo->awarded_points);

        $this->assertSame(2, GradingController::sinRevisar($survey->id, $this->bloques($survey)));
        $this->assertSame(['q2' => 2], GradingController::sinRevisarPorPregunta($survey->id, $this->bloques($survey)));

        // Por entrega: las dos pendientes deben sus 3 puntos, las acertadas nada
        $porEntrega = GradingController::puntosSinRevisarPorEntrega(
            $survey->id,
            $this->bloques($survey),
            [$nilo->response_id, $mayusculas->response_id, $elNilo->response_id, $rioNilo->response_id]
        );

        $this->assertSame([$elNilo->response_id, $rioNilo->response_id], array_keys($porEntrega));
        $this->assertEquals(3, $porEntrega[$elNilo->response_id]);
        $this->assertEquals(3, $porEntrega[$rioNilo->response_id]);
    }

    /** El aviso de resultados deja de decir que no hay nada que mirar. */
    public function test_the_results_page_sends_the_author_to_review_them(): void
    {
        $autor = User::factory()->create();
        $survey = $this->examen($autor);

        $this->responder($survey, 'NILO');
        $this->responder($survey, 'el Nilo');
        $this->responder($survey, 'río Nilo');

        $this->actingAs($autor)
            ->get(route('results.show', $survey))
            ->assertOk()
            ->assertSee('Corregir a mano · 2 sin revisar');
    }

    /** «Dar por buena»: un toque, 3 puntos mas, y deja de estar pendiente. */
    public function test_marking_as_good_raises_the_score_by_three_and_clears_it(): void
    {
        $autor = User::factory()->create();
        $survey = $this->examen($autor);

        $elNilo = $this->responder($survey, 'el Nilo');
        $antes = (float) $elNilo->response->fresh()->score;

        $this->assertSame(9.0, $antes, 'Solo la pregunta de opción puntuó');

        $this->actingAs($autor)
            ->put(route('results.corregir.guardar', $survey), [
                'pregunta' => 'q2',
                'page' => 1,
                // Así llega del formulario: las casillas vacías viajan también
                'notas' => [$elNilo->id => ''],
                'buena' => $elNilo->id,
            ])
            ->assertRedirect(route('results.corregir', ['survey' => $survey->id, 'pregunta' => 'q2', 'page' => 1]));

        $guardada = $elNilo->fresh();

        $this->assertSame(3.0, (float) $guardada->awarded_points);
        $this->assertNotNull($guardada->graded_at);

        $entrega = $guardada->response->fresh();
        $this->assertSame($antes + 3, (float) $entrega->score);

        // La nota sigue siendo la suma de awarded_points: no hay segunda fuente
        $this->assertSame(
            (float) Answer::where('response_id', $entrega->id)->sum('awarded_points'),
            (float) $entrega->score
        );
        $this->assertSame(12.0, (float) $entrega->max_score);

        $this->assertSame(0, GradingController::sinRevisar($survey->id, $this->bloques($survey)));
    }

    /** La pantalla guarda la fila sola y recibe la nota nueva para pintarla. */
    public function test_marking_as_good_over_json_answers_with_the_new_mark(): void
    {
        $autor = User::factory()->create();
        $survey = $this->examen($autor);

        $elNilo = $this->responder($survey, 'el Nilo');
        $this->responder($survey, 'río Nilo');

        $this->actingAs($autor)
            ->putJson(route('results.corregir.guardar', $survey), [
                'pregunta' => 'q2',
                'buena' => $elNilo->id,
            ])
            ->assertOk()
            ->assertJson([
                'guardadas' => 1,
                'filas' => [$elNilo->id => ['puntos' => 3, 'nota' => 12, 'maximo' => 12]],
                'pendientes' => 1,
            ]);
    }

    /** Y poner un 0 tambien la resuelve: es haberla mirado. */
    public function test_a_zero_by_hand_resolves_it_without_changing_the_score(): void
    {
        $autor = User::factory()->create();
        $survey = $this->examen($autor);

        $amazonas = $this->responder($survey, 'Amazonas');

        $this->actingAs($autor)
            ->putJson(route('results.corregir.guardar', $survey), [
                'pregunta' => 'q2',
                'notas' => [$amazonas->id => 0],
            ])
            ->assertOk()
            ->assertJson(['pendientes' => 0]);

        $this->assertNotNull($amazonas->fresh()->graded_at);
        $this->assertSame(9.0, (float) $amazonas->response->fresh()->score);
    }

    /**
     * La pantalla: las que no coincidieron primero y señaladas, con el
     * botón de un toque; las acertadas plegadas al final.
     */
    public function test_the_screen_puts_the_mismatches_first_and_folds_the_matches(): void
    {
        $autor = User::factory()->create();
        $survey = $this->examen($autor);

        // Llegan mezcladas, como en el examen real
        $this->responder($survey, 'NILO');
        $this->responder($survey, 'el Nilo');
        $this->responder($survey, 'nilo');
        $this->responder($survey, 'río Nilo');

        $html = $this->actingAs($autor)
            ->get(route('results.corregir', ['survey' => $survey, 'pregunta' => 'q2']))
            ->assertOk()
            // El enunciado sale del encabezado numerado, no «Pregunta 3»
            ->assertSee('¿Qué río pasa por Egipto?')
            ->assertSee('No coincide con la clave:', false)
            ->assertSee('Dar por buena')
            ->assertSee('Coinciden con la clave')
            ->getContent();

        // Solo el formulario: el marco de la página no cuenta
        $html = mb_substr($html, mb_strpos($html, 'id="formCorreccion"'));

        $elNilo = mb_strpos($html, '>el Nilo<');
        $rioNilo = mb_strpos($html, '>río Nilo<');
        $mayusculas = mb_strpos($html, '>NILO<');
        $plegadas = mb_strpos($html, '<details');

        $this->assertNotFalse($elNilo);
        $this->assertNotFalse($rioNilo);
        $this->assertNotFalse($mayusculas);

        $this->assertLessThan($mayusculas, $elNilo, 'Las que no coinciden van antes que las acertadas');
        $this->assertLessThan($mayusculas, $rioNilo);
        $this->assertLessThan($plegadas, $rioNilo, 'Las pendientes no van dentro de lo plegado');
        $this->assertGreaterThan($plegadas, $mayusculas, 'Las acertadas van plegadas');

        // Un botón «Dar por buena» por pendiente, ninguno en las acertadas
        // (con value=: el guion de la página también nombra button[name="buena"])
        $this->assertSame(2, substr_count($html, 'name="buena" value='));
        $this->assertSame(2, substr_count($html, 'No coincide con la clave:'));
    }

    /**
     * Intro en una casilla envía con el PRIMER botón del formulario. Si ese
     * fuera un «Dar por buena», escribir una nota y pulsar Intro le daría
     * los puntos completos a la fila de arriba.
     */
    public function test_the_default_button_of_the_form_is_save_not_mark_as_good(): void
    {
        $autor = User::factory()->create();
        $survey = $this->examen($autor);
        $this->responder($survey, 'el Nilo');

        $html = $this->actingAs($autor)
            ->get(route('results.corregir', ['survey' => $survey, 'pregunta' => 'q2']))
            ->assertOk()
            ->getContent();

        $formulario = mb_substr($html, mb_strpos($html, 'id="formCorreccion"'));

        preg_match('/<button[^>]*type="submit"[^>]*>/', $formulario, $primero);

        $this->assertNotEmpty($primero);
        $this->assertStringNotContainsString('name="buena"', $primero[0]);
        $this->assertStringContainsString('btn-primary', $primero[0]);
    }

    /** Los atajos se anuncian en pantalla: si no se ven, no existen. */
    public function test_the_keyboard_shortcuts_are_announced(): void
    {
        $autor = User::factory()->create();
        $survey = $this->examen($autor);
        $this->responder($survey, 'el Nilo');

        $this->actingAs($autor)
            ->get(route('results.corregir', ['survey' => $survey, 'pregunta' => 'q2']))
            ->assertOk()
            ->assertSee('Atajos')
            ->assertSee('dar por buena')
            ->assertSee('poner cero')
            // Y lo que hacen se anuncia a quien no ve la fila cambiar
            ->assertSee('aria-live="polite"', false);
    }

    /** Una respuesta en blanco no se toca: ni pendiente, ni «buena», ni casilla. */
    public function test_a_blank_answer_is_left_alone(): void
    {
        $autor = User::factory()->create();
        $survey = $this->examen($autor);

        $blanco = $this->responder($survey, null);

        $this->assertSame(0, GradingController::sinRevisar($survey->id, $this->bloques($survey)));

        $this->actingAs($autor)
            ->get(route('results.corregir', ['survey' => $survey, 'pregunta' => 'q2']))
            ->assertOk()
            ->assertSee('En blanco')
            ->assertDontSee('name="notas['.$blanco->id.']"', false);

        $this->actingAs($autor)
            ->put(route('results.corregir.guardar', $survey), [
                'pregunta' => 'q2', 'page' => 1, 'buena' => $blanco->id,
            ])
            ->assertSessionHasErrors('notas.'.$blanco->id);

        $this->assertNull($blanco->fresh()->graded_at);
        $this->assertNotSame(3.0, (float) $blanco->fresh()->awarded_points);
    }

    /** Guardar la página no marca como revisadas las que nadie miró. */
    public function test_saving_does_not_mark_what_nobody_looked_at(): void
    {
        $autor = User::factory()->create();
        $survey = $this->examen($autor);

        $elNilo = $this->responder($survey, 'el Nilo');
        $rioNilo = $this->responder($survey, 'río Nilo');

        $this->actingAs($autor)
            ->put(route('results.corregir.guardar', $survey), [
                'pregunta' => 'q2', 'page' => 1,
                'notas' => [$elNilo->id => 3, $rioNilo->id => ''],
            ])
            ->assertRedirect();

        $this->assertNotNull($elNilo->fresh()->graded_at);
        $this->assertNull($rioNilo->fresh()->graded_at);
        $this->assertSame(1, GradingController::sinRevisar($survey->id, $this->bloques($survey)));
    }

    /**
     * Cambiar la clave despues no da por resueltas las que sacaron 0.
     *
     * Se lee el veredicto guardado (awarded_points), no se vuelve a comparar
     * contra la clave de hoy: si el autor cambia «Nilo» por «río Nilo», la de
     * Elena sigue con 0 y tiene que seguir apareciendo para revisarla.
     */
    public function test_changing_the_key_later_does_not_hide_zero_scored_answers(): void
    {
        $autor = User::factory()->create();
        $survey = $this->examen($autor);

        $rioNilo = $this->responder($survey, 'río Nilo');

        $estado = $survey->builder_state;
        $estado['blocks'][2]['props']['correct'] = 'río Nilo';
        $survey->update(['builder_state' => $estado]);

        $this->assertSame(0.0, (float) $rioNilo->fresh()->awarded_points);
        $this->assertSame(1, GradingController::sinRevisar($survey->id, $this->bloques($survey)));
    }

    /**
     * Entregas anteriores a awarded_points: sin veredicto guardado se compara
     * con la clave como QuizGrader, sin mayusculas y sin confundir tildes.
     */
    public function test_answers_from_before_awarded_points_compare_against_the_key(): void
    {
        $autor = User::factory()->create();
        $survey = $this->examen($autor);

        $plantilla = $this->responder($survey, 'Nilo');

        $viejas = [];

        foreach (['Nilo', ' nilo ', 'el Nilo', 'Níló'] as $texto) {
            $viejas[$texto] = DB::table('answers')->insertGetId([
                'response_id' => $plantilla->response_id,
                'block_id' => 'q2',
                'block_index' => 2,
                'value' => $texto,
                'awarded_points' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        // «Nilo» y « nilo » coinciden; «el Nilo» y «Níló» no
        $this->assertSame(2, GradingController::sinRevisar($survey->id, $this->bloques($survey)));
    }

    /** Sin clave sigue como estaba: todo lo que tiene texto esta pendiente. */
    public function test_without_a_key_every_written_answer_is_still_pending(): void
    {
        $autor = User::factory()->create();
        $survey = $this->examen($autor, clave: '');

        $this->responder($survey, 'Nilo');
        $this->responder($survey, 'el Nilo');
        $this->responder($survey, null);

        $this->assertSame(2, GradingController::sinRevisar($survey->id, $this->bloques($survey)));
    }
}
