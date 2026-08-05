<?php

namespace Tests\Feature;

use App\Models\Survey;
use App\Models\User;
use App\Support\QuizChecklist;
use App\Support\QuizGrader;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * El examen existe como decision, no como efecto colateral.
 *
 * Antes una encuesta se volvia examen porque alguien habia escrito un numero
 * de puntos en el inspector: nadie lo elegia, nada lo anunciaba y nada lo
 * comprobaba. Ademas store() fijaba allow_multiple_responses a true para todo
 * el mundo, asi que todo examen nacia admitiendo intentos infinitos — y un
 * examen que se puede repetir sin limite no mide nada, porque quien repite
 * termina acertando.
 */
class CrearExamenTest extends TestCase
{
    use RefreshDatabase;

    /** Crea por la ruta real, que es donde vive la decision. */
    private function crear(User $autor, string $titulo, ?string $tipo = null): Survey
    {
        $campos = ['title' => $titulo];

        if ($tipo !== null) {
            $campos['tipo'] = $tipo;
        }

        $this->actingAs($autor)
            ->post(route('surveys.store'), $campos)
            ->assertRedirect();

        return Survey::where('title', $titulo)->firstOrFail();
    }

    private function crearDesdePlantillaDeExamen(User $autor, string $titulo): Survey
    {
        $this->actingAs($autor)
            ->post(route('surveys.createFromTemplate'), [
                'template_id' => 'examen_conocimientos',
                'title' => $titulo,
            ])
            ->assertRedirect();

        return Survey::where('title', $titulo)->firstOrFail();
    }

    /**
     * Elegir examen lo declara antes de escribir la primera pregunta.
     *
     * Es lo que separa "quise un examen" de "se me convirtio en uno": con la
     * intencion guardada, el editor puede avisar de lo que falta en vez de
     * esperar a deducirlo de los puntos.
     */
    public function test_choosing_exam_declares_it_before_the_first_question(): void
    {
        $survey = $this->crear(User::factory()->create(), 'Parcial de historia', 'examen');

        $this->assertTrue(
            QuizGrader::isQuiz($survey->settings_json, []),
            'Se eligio examen y la encuesta no quedo declarada como tal.'
        );

        $this->assertTrue($survey->settings_json['quiz']['enabled']);
    }

    /** La nota de corte sale de QuizGrader, no de un numero escrito aparte. */
    public function test_the_new_exam_starts_with_the_default_pass_mark(): void
    {
        $survey = $this->crear(User::factory()->create(), 'Parcial de biologia', 'examen');

        $this->assertSame(
            QuizGrader::APROBADO_POR_DEFECTO,
            QuizGrader::passMark($survey->settings_json)
        );
    }

    /**
     * La nota se muestra; la clave no.
     *
     * Son dos decisiones distintas a proposito: quien entrega una vez se lleva
     * las respuestas correctas y se las puede pasar al siguiente.
     */
    public function test_the_new_exam_shows_the_score_but_not_the_answer_key(): void
    {
        $survey = $this->crear(User::factory()->create(), 'Parcial de quimica', 'examen');

        $this->assertTrue(QuizGrader::showsScore($survey->settings_json));
        $this->assertFalse(QuizGrader::showsAnswers($survey->settings_json));
    }

    /** Un examen no nace admitiendo intentos infinitos. */
    public function test_an_exam_is_not_born_accepting_endless_attempts(): void
    {
        $survey = $this->crear(User::factory()->create(), 'Parcial de fisica', 'examen');

        $this->assertFalse(
            $survey->allow_multiple_responses,
            'Un examen que se puede repetir sin limite no mide nada.'
        );
    }

    /** Elegir encuesta se comporta como siempre: sin nota y con reintentos. */
    public function test_choosing_survey_leaves_it_ungraded(): void
    {
        $survey = $this->crear(User::factory()->create(), 'Clima laboral', 'encuesta');

        $this->assertArrayNotHasKey('quiz', $survey->settings_json);
        $this->assertFalse(QuizGrader::isQuiz($survey->settings_json, $survey->builder_state['blocks'] ?? []));
        $this->assertTrue($survey->allow_multiple_responses);
    }

    /**
     * Sin tipo tambien es una encuesta.
     *
     * Es lo que hacia esta pantalla desde el principio, y lo que siguen
     * haciendo las pruebas que crean encuestas mandando solo el titulo.
     */
    public function test_without_a_type_it_is_still_a_survey(): void
    {
        $survey = $this->crear(User::factory()->create(), 'Encuesta sin tipo');

        $this->assertArrayNotHasKey('quiz', $survey->settings_json);
        $this->assertTrue($survey->allow_multiple_responses);
    }

    /** Un tipo inventado no crea nada a medias: se rechaza al validar. */
    public function test_an_unknown_type_is_rejected(): void
    {
        $autor = User::factory()->create();

        $this->actingAs($autor)
            ->post(route('surveys.store'), ['title' => 'Cosa rara', 'tipo' => 'quiz'])
            ->assertSessionHasErrors('tipo');

        $this->assertDatabaseMissing('surveys', ['title' => 'Cosa rara']);
    }

    /** La eleccion tiene que estar a la vista, no escondida en el editor. */
    public function test_the_create_screen_asks_which_of_the_two(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('surveys.create'))
            ->assertOk()
            ->assertSee('name="tipo" value="encuesta"', false)
            ->assertSee('name="tipo" value="examen"', false)
            ->assertSee('Examen (con nota)');
    }

    /**
     * La plantilla de examen se puede recorrer entera sin configurar nada.
     *
     * Trae puntos y respuestas correctas puestos: si ademas hubiera que abrir
     * los ajustes para declararla, entregaria un examen que no corrige.
     */
    public function test_the_exam_template_arrives_ready_to_grade(): void
    {
        $survey = $this->crearDesdePlantillaDeExamen(User::factory()->create(), 'Examen de prueba');

        $bloques = $survey->builder_state['blocks'];

        $conPuntos = array_filter($bloques, fn ($b) => (float) ($b['props']['points'] ?? 0) > 0);
        $conClave = array_filter($bloques, fn ($b) => ! empty($b['props']['correct']));

        $this->assertGreaterThanOrEqual(5, count($conPuntos), 'La plantilla de examen no trae preguntas puntuadas.');
        $this->assertGreaterThanOrEqual(4, count($conClave), 'La plantilla de examen no trae respuestas correctas.');

        $this->assertGreaterThan(0, QuizGrader::totalPoints($bloques));
        $this->assertTrue(
            QuizGrader::corrige($survey->settings_json, $bloques),
            'La plantilla se llama examen pero no calificaria nada.'
        );
        $this->assertFalse($survey->allow_multiple_responses);
    }

    /**
     * Y llega sin nada pendiente de arreglar.
     *
     * Una clave que no esta entre las opciones, o fuera del rango de la
     * escala, es un fallo que no se ve mirando la hoja: la pregunta
     * simplemente no la acierta nadie nunca.
     */
    public function test_the_exam_template_has_nothing_left_to_fix(): void
    {
        $survey = $this->crearDesdePlantillaDeExamen(User::factory()->create(), 'Examen revisado');

        $graves = array_values(array_filter(
            QuizChecklist::revisar($survey->builder_state['blocks'], $survey->settings_json),
            fn ($aviso) => $aviso['gravedad'] === 'alta'
        ));

        $this->assertSame([], $graves, 'La plantilla de examen llega con avisos graves.');
    }

    /**
     * Una pregunta de texto libre con puntos y sin clave es a proposito.
     *
     * Es la mitad del flujo que se corrige a mano, y la plantilla la muestra
     * en vez de dejarla para que la descubra el autor con las respuestas ya
     * entregadas.
     */
    public function test_the_exam_template_includes_a_hand_graded_question(): void
    {
        $survey = $this->crearDesdePlantillaDeExamen(User::factory()->create(), 'Examen a mano');

        $aMano = array_filter(
            $survey->builder_state['blocks'],
            fn ($b) => QuizGrader::esTextoLibre($b['kind'] ?? '')
                && (float) ($b['props']['points'] ?? 0) > 0
                && empty($b['props']['correct'])
        );

        $this->assertNotEmpty($aMano);
    }

    /** Las nueve plantillas que no son examen siguen sin puntuar nada. */
    public function test_the_other_templates_stay_plain_surveys(): void
    {
        $autor = User::factory()->create();

        $this->actingAs($autor)
            ->post(route('surveys.createFromTemplate'), [
                'template_id' => 'customer_satisfaction',
                'title' => 'Encuesta de plantilla',
            ])
            ->assertRedirect();

        $survey = Survey::where('title', 'Encuesta de plantilla')->firstOrFail();

        $this->assertFalse(QuizGrader::isQuiz($survey->settings_json, $survey->builder_state['blocks']));
        $this->assertSame(0.0, QuizGrader::totalPoints($survey->builder_state['blocks']));
        $this->assertTrue($survey->allow_multiple_responses);
    }

    /** En la lista, un examen se distingue de un vistazo. */
    public function test_the_listing_marks_the_exam(): void
    {
        $autor = User::factory()->create();
        $this->crear($autor, 'Parcial de geografia', 'examen');

        $this->actingAs($autor)
            ->get(route('surveys.index'))
            ->assertOk()
            ->assertSee('>Examen<', false);
    }

    /** Y una encuesta normal no lleva el distintivo. */
    public function test_the_listing_leaves_a_plain_survey_unmarked(): void
    {
        $autor = User::factory()->create();
        $this->crear($autor, 'Clima laboral', 'encuesta');

        $this->actingAs($autor)
            ->get(route('surveys.index'))
            ->assertOk()
            ->assertDontSee('Examen');
    }

    /** El panel usa el mismo distintivo que la lista. */
    public function test_the_dashboard_marks_the_exam_too(): void
    {
        $autor = User::factory()->create();
        $this->crear($autor, 'Parcial de lengua', 'examen');

        $this->actingAs($autor)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('>Examen<', false);
    }

    /**
     * Poner puntos a mano sigue convirtiendo la encuesta en examen.
     *
     * Elegir el tipo al crear se suma al camino que ya existia; si lo
     * reemplazara, cada encuesta con puntos que ya esta guardada dejaria de
     * corregir de golpe.
     */
    public function test_typing_points_still_turns_a_survey_into_an_exam(): void
    {
        $autor = User::factory()->create();
        $survey = $this->crear($autor, 'Encuesta que se volvio examen', 'encuesta');

        $this->actingAs($autor)
            ->postJson(route('builder.autosave', $survey), [
                'builder_state' => ['v' => 2, 'page' => null, 'blocks' => [[
                    'id' => 'p1',
                    'kind' => 'q_radio',
                    'x' => 70, 'y' => 120, 'w' => 654, 'h' => 260,
                    'props' => [
                        'html' => '¿Cuál es la capital de Francia?',
                        'options' => ['Madrid', 'París'],
                        'points' => 3,
                        'correct' => 'París',
                        'page' => 0,
                    ],
                ]]],
            ])->assertOk();

        $survey = $survey->fresh();

        $this->assertTrue(QuizGrader::isQuiz($survey->settings_json, $survey->builder_state['blocks']));
    }

    /**
     * "Una entrega por persona" solo se puede cumplir sabiendo quien es.
     *
     * El examen nacia anonimo y con un solo intento. Con respondente anonimo
     * el guardia de duplicados compara el hash de la IP, asi que en un aula o
     * una oficina detras de un NAT el primero que entrega bloquea a todos los
     * demas: la pantalla les dice "Ya respondiste esta encuesta" y sus
     * respuestas no se guardan. La tarjeta de creacion prometia una entrega
     * por persona y lo que se aplicaba era una por IP.
     */
    public function test_an_exam_identifies_who_takes_it(): void
    {
        $autor = User::factory()->create();

        $this->actingAs($autor)
            ->post(route('surveys.store'), ['title' => 'Examen de historia', 'tipo' => 'examen'])
            ->assertRedirect();

        $examen = Survey::where('title', 'Examen de historia')->firstOrFail();

        $this->assertSame('registered', $examen->response_mode);
        $this->assertFalse((bool) $examen->allow_multiple_responses);
    }

    /** Una encuesta normal sigue admitiendo respuesta anonima. */
    public function test_a_plain_survey_stays_anonymous(): void
    {
        $autor = User::factory()->create();

        $this->actingAs($autor)
            ->post(route('surveys.store'), ['title' => 'Clima laboral'])
            ->assertRedirect();

        $encuesta = Survey::where('title', 'Clima laboral')->firstOrFail();

        $this->assertSame('anonymous', $encuesta->response_mode);
        $this->assertTrue((bool) $encuesta->allow_multiple_responses);
    }

    /**
     * Y la tarjeta tiene que decir lo que de verdad pasa: si pide iniciar
     * sesion, se dice antes de elegir, no al repartir el enlace.
     */
    public function test_the_card_says_the_exam_asks_for_a_session(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('surveys.create'))
            ->assertOk()
            ->assertSee('iniciar sesión', false);
    }
}
