<?php

namespace Tests\Feature;

use App\Models\Survey;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Lo que la pagina publica deja preparado en el HTML para que survey.js la
 * haga responder: avance, destino del foco al cambiar de hoja, marcas de
 * obligatoria, controles alcanzables con teclado, borrador local y cierre.
 *
 * La logica de survey.js se prueba en resources/js/__tests__/survey.test.js;
 * aqui se comprueba la otra mitad del contrato, la que se ve sin navegador.
 * Si el HTML deja de llevar estas marcas, el JS no tiene donde engancharse y
 * la pagina vuelve a quedarse muda sin que ningun test de JS lo note.
 */
class PaginaPublicaVivaTest extends TestCase
{
    use RefreshDatabase;

    private function publicar(array $bloques, array $extra = []): Survey
    {
        return Survey::create(array_merge([
            'user_id' => User::factory()->create()->id,
            'title' => 'Encuesta viva',
            'status' => 'published',
            'response_mode' => 'anonymous',
            'allow_multiple_responses' => true,
            'is_public' => true,
            'visibility' => 'public',
            'share_token' => (string) Str::uuid(),
            'builder_state' => ['v' => 2, 'page' => null, 'blocks' => $bloques],
        ], $extra));
    }

    private function radio(string $id, int $y, int $hoja = 0, bool $obligatoria = false): array
    {
        return ['id' => $id, 'kind' => 'q_radio', 'x' => 40, 'y' => $y, 'w' => 500,
            'props' => ['html' => "¿Pregunta {$id}?", 'options' => ['Sí', 'No'],
                'required' => $obligatoria, 'page' => $hoja]];
    }

    private function html(Survey $survey): string
    {
        return $this->get(route('surveys.public.show', $survey->share_token))
            ->assertOk()
            ->getContent();
    }

    /**
     * Con varias hojas hay una barra de avance pegada arriba que dice en cual
     * se esta, y cada hoja tiene un titulo que puede recibir el foco.
     *
     * Antes el unico indicador estaba debajo de la hoja, fuera de la pantalla,
     * y al pulsar Siguiente el foco caia al <body>.
     */
    public function test_several_sheets_show_progress_and_a_focus_target_per_sheet(): void
    {
        $html = $this->html($this->publicar([
            $this->radio('a', 40, 0),
            $this->radio('b', 40, 1),
        ]));

        $this->assertStringContainsString('class="progreso pegajoso"', $html);
        $this->assertMatchesRegularExpression('/role="progressbar"[^>]*aria-valuemin="0"/s', $html);
        $this->assertStringContainsString('data-progreso-hoja>Hoja 1 de 2</span>', $html);

        preg_match_all('/<h2 class="visualmente-oculto" tabindex="-1" data-hoja-titulo>(.*?)<\/h2>/', $html, $titulos);
        $this->assertSame(['Hoja 1 de 2', 'Hoja 2 de 2'], $titulos[1]);

        // "Paso" era la palabra vieja: una encuesta impresa en A4 tiene hojas
        $this->assertStringNotContainsString('Paso 1 de', $html);
    }

    /** Con una sola hoja el avance mide preguntas respondidas. */
    public function test_a_single_sheet_counts_answered_questions(): void
    {
        $html = $this->html($this->publicar([
            $this->radio('a', 40),
            $this->radio('b', 300),
            ['id' => 't', 'kind' => 'text', 'x' => 40, 'y' => 560, 'w' => 500, 'props' => ['html' => 'Gracias']],
        ]));

        $this->assertStringContainsString('data-progreso-hoja>Tu avance</span>', $html);
        // El texto no es pregunta: el total son las dos preguntas
        $this->assertStringContainsString('0 de 2 respondidas', $html);
        $this->assertStringNotContainsString('data-hoja-titulo', $html);
    }

    /** Una encuesta sin preguntas no pinta una barra que no mide nada. */
    public function test_no_progress_bar_without_questions(): void
    {
        $html = $this->html($this->publicar([
            ['id' => 't', 'kind' => 'text', 'x' => 40, 'y' => 40, 'w' => 500, 'props' => ['html' => 'Solo texto']],
        ]));

        $this->assertStringNotContainsString('role="progressbar"', $html);
    }

    /**
     * La obligatoria se marca en el bloque, tambien en casillas.
     *
     * Las casillas no pueden llevar required nativo (lo exigiria en cada una),
     * asi que sin la marca el navegador nunca avisaba y el servidor rebotaba
     * la entrega con un error arriba de la pagina.
     */
    public function test_required_questions_are_marked_on_the_block(): void
    {
        $html = $this->html($this->publicar([
            ['id' => 'c', 'kind' => 'q_check', 'x' => 40, 'y' => 40, 'w' => 500,
                'props' => ['html' => '¿Cuáles?', 'options' => ['A', 'B'], 'required' => true]],
            $this->radio('r', 300, 0, false),
        ]));

        $this->assertMatchesRegularExpression('/data-block-id="c"[^>]*data-obligatoria="1"/s', $html);
        $this->assertDoesNotMatchRegularExpression('/data-block-id="r"[^>]*data-obligatoria/s', $html);
    }

    /**
     * Si/No, escala, numerica y NPS se contestan con teclado.
     *
     * Sus radios iban con display:none, que los saca del orden de tabulacion
     * y del arbol de accesibilidad: en la encuesta de satisfaccion eran doce
     * de veintiocho campos.
     */
    public function test_button_like_answers_stay_reachable_by_keyboard(): void
    {
        $html = $this->html($this->publicar([
            ['id' => 'y', 'kind' => 'q_yesno', 'x' => 40, 'y' => 40, 'w' => 500, 'props' => ['html' => '¿Sí o no?']],
            ['id' => 's', 'kind' => 'q_scale', 'x' => 40, 'y' => 200, 'w' => 500, 'props' => ['html' => '¿Cuánto?', 'min' => 1, 'max' => 5]],
            ['id' => 'n', 'kind' => 'q_numeric', 'x' => 40, 'y' => 360, 'w' => 500, 'props' => ['html' => '¿Número?', 'min' => 1, 'max' => 10]],
            ['id' => 'p', 'kind' => 'q_nps', 'x' => 40, 'y' => 520, 'w' => 500, 'props' => ['html' => '¿Nos recomendarías?']],
        ]));

        preg_match_all('/<input type="radio"[^>]*>/', $html, $radios);

        $this->assertCount(2 + 5 + 10 + 11, $radios[0]);

        foreach ($radios[0] as $radio) {
            $this->assertStringNotContainsString('display:none', $radio);
            $this->assertStringContainsString('visualmente-oculto', $radio);
        }

        // Cada grupo se anuncia como grupo de opciones
        $this->assertSame(4, substr_count($html, 'role="radiogroup"'));
    }

    /**
     * Un control sin etiqueta propia se nombra con el enunciado.
     *
     * Las plantillas dejan el campo de texto sin html y ponen la pregunta en
     * el encabezado numerado: el input no tenia ningun nombre accesible.
     */
    public function test_controls_without_their_own_label_are_named_by_the_heading(): void
    {
        $html = $this->html($this->publicar([
            ['id' => 'h', 'kind' => 'number_heading', 'x' => 40, 'y' => 40, 'w' => 500,
                'props' => ['html' => '¿Qué río pasa por Egipto?', 'sectionNumber' => '04']],
            ['id' => 't', 'kind' => 'q_text', 'x' => 40, 'y' => 120, 'w' => 500, 'props' => ['html' => '']],
        ]));

        $this->assertMatchesRegularExpression(
            '/<input\s+type="text"[^>]*aria-label="¿Qué río pasa por Egipto\?"/su',
            $html
        );
    }

    /**
     * El formulario lleva lo que survey.js necesita, y la validacion nativa
     * no se apaga en el HTML: sin JS el navegador sigue avisando.
     */
    public function test_the_form_is_wired_for_the_script_and_keeps_native_validation(): void
    {
        $survey = $this->publicar([$this->radio('a', 40, 0, true)]);
        $html = $this->html($survey);

        $envio = route('surveys.public.submit', $survey->share_token);

        $this->assertStringContainsString('data-encuesta data-borrador="'.$envio.'"', $html);
        $this->assertDoesNotMatchRegularExpression('/<form[^>]*novalidate/i', $html);
        $this->assertStringContainsString('data-enviar', $html);
        $this->assertStringContainsString('<span data-enviar-texto>Enviar respuestas</span>', $html);
        $this->assertStringContainsString('data-borrador-aviso', $html);
        $this->assertMatchesRegularExpression('/data-anuncio role="status" aria-live="polite"/', $html);
    }

    /**
     * Despues de entregar no vuelve a salir la hoja vacia debajo del gracias.
     *
     * Se leia como si el envio no hubiera llegado e invitaba a mandarlo otra
     * vez. La marca data-borrador-enviado es la que hace que survey.js borre
     * el borrador local de esa encuesta.
     */
    public function test_after_submitting_the_closing_replaces_the_form(): void
    {
        $survey = $this->publicar([$this->radio('a', 40)]);

        $html = $this->followingRedirects()
            ->post(route('surveys.public.submit', $survey->share_token), ['answers' => [0 => 'Sí']])
            ->assertOk()
            ->getContent();

        $this->assertStringNotContainsString('data-encuesta', $html);
        $this->assertStringNotContainsString('Enviar respuestas', $html);
        $this->assertStringContainsString(
            'data-borrador-enviado="'.route('surveys.public.submit', $survey->share_token).'"',
            $html
        );
        $this->assertStringContainsString('<div class="alert alert-success">', $html);
        $this->assertStringContainsString('Enviar otra respuesta', $html);
    }

    /** Si la encuesta admite una sola respuesta, no se ofrece otra. */
    public function test_no_second_answer_is_offered_when_only_one_is_allowed(): void
    {
        $survey = $this->publicar([$this->radio('a', 40)], ['allow_multiple_responses' => false]);

        $html = $this->followingRedirects()
            ->post(route('surveys.public.submit', $survey->share_token), ['answers' => [0 => 'Sí']])
            ->assertOk()
            ->getContent();

        $this->assertStringNotContainsString('Enviar otra respuesta', $html);
        $this->assertStringContainsString('Ya puedes cerrar esta pestaña.', $html);
    }

    /**
     * La nota es una cifra grande, y el texto ya es la cifra final: .cuenta
     * solo anima el camino desde cero, sin JS se lee igual.
     */
    public function test_the_score_is_a_number_that_reads_without_script(): void
    {
        $survey = $this->publicar([
            ['id' => 'q', 'kind' => 'q_radio', 'x' => 0, 'y' => 0, 'w' => 300,
                'props' => ['html' => 'Capital de Francia', 'options' => ['París', 'Roma'],
                    'points' => 2, 'correct' => 'París']],
        ], ['settings_json' => ['quiz' => ['enabled' => true, 'showScore' => true]]]);

        $html = $this->followingRedirects()
            ->post(route('surveys.public.submit', $survey->share_token), ['answers' => [0 => 'París']])
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('<span class="cuenta" data-hasta="100">100</span>', $html);
        // Una sola cifra no se dibuja como dona
        $this->assertStringNotContainsString('conic-gradient', $html);
    }

    /** Todo el movimiento nuevo se apaga para quien pidio menos. */
    public function test_reduced_motion_switches_the_new_motion_off(): void
    {
        $vista = file_get_contents(resource_path('views/surveys/public/show.blade.php'));

        preg_match_all('/@media \(prefers-reduced-motion: reduce\)\s*\{(.*?)\n        \}/s', $vista, $bloques);
        $reglas = implode("\n", $bloques[1]);

        foreach (['.survey-page.hoja-entra', '.progreso-relleno', '.q-opt', '.star-icon', '.submit-giro'] as $selector) {
            $this->assertStringContainsString($selector, $reglas, "$selector sigue moviendose con movimiento reducido");
        }
    }
}
