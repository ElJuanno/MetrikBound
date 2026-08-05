<?php

namespace Tests\Feature;

use App\Models\Survey;
use App\Models\User;
use App\Support\AnswerFiles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Probar la propia encuesta no puede ensuciar los resultados.
 *
 * El dueno abria su encuesta con ?mode=anon para ver como quedaba, la
 * entregaba, y esa entrega se guardaba como una respuesta de verdad: entraba
 * en el promedio, en el recuento de aprobados y en la tabla de personas. No
 * hay ninguna pantalla del producto que permita borrar una respuesta, asi que
 * quedaba ahi para siempre y desviaba la unica cifra que el autor mira.
 *
 * El arreglo es no escribir: se corrige en memoria y se devuelve la misma
 * correccion que vera quien responda.
 */
class VistaPreviaNoEnsuciaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Para poder afirmar que una prueba no deja ni el archivo adjunto
        Storage::fake(AnswerFiles::disk());
    }

    /** Dos preguntas puntuadas: 4 + 6 puntos. */
    private function preguntas(): array
    {
        return [
            [
                'id' => 'p1',
                'kind' => 'q_radio',
                'x' => 70, 'y' => 120, 'w' => 654, 'h' => 300,
                'props' => [
                    'html' => '¿Cuál es la capital de Francia?',
                    'options' => ['Madrid', 'París', 'Roma'],
                    'points' => 4,
                    'correct' => 'París',
                    'page' => 0,
                ],
            ],
            [
                'id' => 'p2',
                'kind' => 'q_numeric',
                'x' => 70, 'y' => 460, 'w' => 654, 'h' => 120,
                'props' => [
                    'html' => '¿Cuántos lados tiene un hexágono?',
                    'points' => 6,
                    'correct' => '6',
                    'page' => 0,
                ],
            ],
        ];
    }

    /** Crea el examen por el camino real: crear, autoguardar y publicar. */
    private function montarExamen(User $autor, bool $publicada = true): Survey
    {
        $this->actingAs($autor)
            ->post(route('surveys.store'), ['title' => 'Examen de geografía'])
            ->assertRedirect();

        $survey = Survey::where('user_id', $autor->id)->firstOrFail();

        $this->actingAs($autor)
            ->postJson(route('builder.autosave', $survey), [
                'builder_state' => ['v' => 2, 'page' => null, 'blocks' => $this->preguntas()],
            ])
            ->assertOk();

        if ($publicada) {
            $this->actingAs($autor)->post(route('surveys.publish', $survey))->assertRedirect();
        }

        return $survey->fresh();
    }

    /** La primera bien y la segunda mal: 4 de 10, o sea 40 %. */
    private function entregar(Survey $survey, ?string $mode = 'anon')
    {
        $url = route('surveys.public.submit', $survey->share_token);

        if ($mode !== null) {
            $url .= '?mode='.$mode;
        }

        return $this->post($url, ['answers' => [0 => 'París', 1 => '4']]);
    }

    /**
     * El nucleo: el dueno entrega en vista previa y no queda nada escrito,
     * pero la correccion vuelve igual.
     */
    public function test_the_owners_preview_submission_is_graded_but_never_stored(): void
    {
        $autor = User::factory()->create();
        $survey = $this->montarExamen($autor);

        $this->actingAs($autor);

        $this->entregar($survey)
            ->assertRedirect()
            ->assertSessionHasNoErrors()
            ->assertSessionHas('quiz_result');

        $this->assertDatabaseCount('responses', 0);
        $this->assertDatabaseCount('answers', 0);

        $resultado = session('quiz_result');

        $this->assertSame(40, $resultado['percentage'], 'La prueba tiene que corregirse igual que una entrega real');
        $this->assertSame(4.0, (float) $resultado['score']);
        $this->assertSame(10.0, (float) $resultado['max']);
    }

    /**
     * La exclusion es del dueno, no del modo.
     *
     * Un tercero puede llegar con ?mode= pegado en la URL — se comparte el
     * enlace tal como esta en la barra del navegador. Para el eso no es una
     * prueba: su respuesta se guarda como cualquier otra.
     */
    public function test_a_stranger_with_the_same_mode_parameter_does_create_a_response(): void
    {
        $autor = User::factory()->create();
        $survey = $this->montarExamen($autor);

        $this->actingAs(User::factory()->create());

        $this->entregar($survey)
            ->assertRedirect()
            ->assertSessionHasNoErrors()
            ->assertSessionMissing('entrega_de_prueba');

        $this->assertDatabaseCount('responses', 1);
        $this->assertDatabaseHas('answers', ['block_id' => 'p1', 'value' => 'París']);
        $this->assertDatabaseHas('responses', ['survey_id' => $survey->id, 'score' => 4]);
    }

    /**
     * El camino que recorre el navegador de verdad.
     *
     * El formulario de la vista previa no manda el modo en la URL: lo lleva en
     * un campo oculto. Si la exclusion solo mirara la query, el arreglo no
     * serviria para nadie que usara el producto en vez de escribir la URL.
     */
    public function test_the_hidden_mode_field_of_the_form_is_enough(): void
    {
        $autor = User::factory()->create();
        $survey = $this->montarExamen($autor);

        $this->actingAs($autor)
            ->post(route('surveys.public.submit', $survey->share_token), [
                'mode' => 'anon',
                'answers' => [0 => 'París', 1 => '4'],
            ])
            ->assertRedirect()
            ->assertSessionHas('entrega_de_prueba');

        $this->assertDatabaseCount('responses', 0);
        $this->assertDatabaseCount('answers', 0);
    }

    /**
     * Y una entrega sin ?mode=, aunque la haga el dueno, se guarda.
     *
     * Es deliberado: en una encuesta de equipo el autor tambien contesta, y
     * descartarle la respuesta en silencio seria perder un dato real. Lo que
     * no puede pasar es que el producto le ofrezca un enlace para mirar su
     * propia encuesta sin marcarlo como prueba — eso lo fija el test de abajo.
     */
    public function test_the_owner_answering_the_real_link_still_counts(): void
    {
        $autor = User::factory()->create();
        $survey = $this->montarExamen($autor);

        $this->actingAs($autor);

        $this->entregar($survey, null)->assertRedirect();

        $this->assertDatabaseCount('responses', 1);
    }

    /**
     * Todo enlace que el producto le da al autor hacia su propia encuesta
     * tiene que llevar el modo de vista previa.
     *
     * El panel ofrecia "Abrir" con la URL limpia, en primer plano: el autor
     * entraba por ahi a probar su examen y su entrega se guardaba como
     * respuesta real, entraba en el promedio y en los aprobados, y el producto
     * no ofrece ninguna forma de borrar una fila de respuesta. La regla de
     * esEntregaDePrueba() estaba bien; el enlace era el que mentia.
     */
    public function test_every_owner_link_to_the_public_survey_declares_preview(): void
    {
        $vistas = ['dashboard.blade.php', 'surveys/index.blade.php', 'results/show.blade.php'];

        $sueltos = [];

        foreach ($vistas as $vista) {
            $ruta = resource_path('views/'.$vista);

            if (! file_exists($ruta)) {
                continue;
            }

            foreach (file($ruta) as $n => $linea) {
                if (! str_contains($linea, "route('surveys.public.show'")) {
                    continue;
                }

                if (! str_contains($linea, 'mode=')) {
                    $sueltos[] = $vista.':'.($n + 1).' → '.trim($linea);
                }
            }
        }

        $this->assertSame(
            [],
            $sueltos,
            "Enlace del autor a su encuesta sin modo de vista previa:\n  ".implode("\n  ", $sueltos)
        );
    }

    /**
     * La cinta tiene que ser inconfundible.
     *
     * Sin ella la pantalla de prueba es identica a la de verdad, y una nota de
     * prueba que se leyo como buena ya no se distingue nunca.
     */
    public function test_the_preview_submission_is_labelled_as_such(): void
    {
        $autor = User::factory()->create();
        $survey = $this->montarExamen($autor);

        $this->actingAs($autor);

        $this->entregar($survey)->assertRedirect();

        $this->get(route('surveys.public.show', $survey->share_token).'?mode=anon')
            ->assertOk()
            ->assertSee('Entrega de prueba: no se guarda.');
    }

    /**
     * El caso de verdad: probar el borrador antes de publicarlo.
     *
     * La vuelta tiene que conservar el ?mode=, o el propio dueno recibe un 404
     * al volver y no llega a ver la correccion que acaba de pedir.
     */
    public function test_previewing_a_draft_returns_to_the_preview(): void
    {
        $autor = User::factory()->create();
        $survey = $this->montarExamen($autor, publicada: false);

        $this->actingAs($autor);

        $this->entregar($survey)
            ->assertRedirect(route('surveys.public.show', $survey->share_token).'?mode=anon');

        $this->assertDatabaseCount('responses', 0);

        $this->get(route('surveys.public.show', $survey->share_token).'?mode=anon')
            ->assertOk()
            ->assertSee('Entrega de prueba: no se guarda.');
    }

    /**
     * Probar dos veces es lo normal, y el guardia de duplicados no puede
     * impedirlo: no hay ninguna respuesta anterior con la que chocar.
     */
    public function test_the_owner_can_test_twice_even_with_one_response_per_person(): void
    {
        $autor = User::factory()->create();
        $survey = $this->montarExamen($autor);
        $survey->update(['allow_multiple_responses' => false]);

        $this->actingAs($autor);

        $this->entregar($survey->fresh())->assertSessionHasNoErrors();
        $this->entregar($survey->fresh())->assertSessionHasNoErrors()->assertSessionHas('quiz_result');

        $this->assertDatabaseCount('responses', 0);
    }

    /** Tampoco queda el archivo adjunto: sin respuesta que lo apunte, nadie podria borrarlo. */
    public function test_a_file_sent_in_a_preview_never_reaches_the_disk(): void
    {
        $autor = User::factory()->create();

        $this->actingAs($autor)->post(route('surveys.store'), ['title' => 'Con adjunto'])->assertRedirect();
        $survey = Survey::where('user_id', $autor->id)->firstOrFail();

        $this->actingAs($autor)
            ->postJson(route('builder.autosave', $survey), [
                'builder_state' => ['v' => 2, 'page' => null, 'blocks' => [[
                    'id' => 'f0', 'kind' => 'q_file', 'x' => 70, 'y' => 120, 'w' => 654, 'h' => 140,
                    'props' => ['html' => 'Adjunta tu currículum', 'page' => 0],
                ]]],
            ])->assertOk();

        $this->actingAs($autor)->post(route('surveys.publish', $survey))->assertRedirect();

        $this->post(route('surveys.public.submit', $survey->fresh()->share_token).'?mode=anon', [
            'answers' => [0 => UploadedFile::fake()->create('curriculum.pdf', 60, 'application/pdf')],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertEmpty(
            Storage::disk(AnswerFiles::disk())->allFiles(),
            'Una prueba dejo el archivo en el disco privado, sin ninguna respuesta que lo apunte'
        );
        $this->assertDatabaseCount('responses', 0);
    }
}
