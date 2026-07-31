<?php

namespace Tests\Feature;

use App\Models\Survey;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Las plantillas ponen el enunciado en el encabezado numerado y dejan la
 * pregunta sin texto propio. La vista publica no lo contemplaba:
 *
 *   - "?? " solo atrapa null, y las plantillas mandan cadena vacia, asi que
 *     se dibujaba una <label> vacia; cuando el valor si era null salia la
 *     palabra "Pregunta", un marcador de posicion publicado a quien responde.
 *   - Peor: el aria-labelledby del grupo de opciones apuntaba a esa etiqueta
 *     vacia, asi que el nombre accesible del grupo era la cadena vacia y un
 *     lector de pantalla lo anunciaba sin decir de que pregunta era. El
 *     atributo existia justo para evitar eso.
 */
class PreguntaSinTextoPropioTest extends TestCase
{
    use RefreshDatabase;

    private function publicar(array $bloques): Survey
    {
        return Survey::create([
            'user_id' => User::factory()->create()->id,
            'title' => 'Encuesta',
            'status' => 'published',
            'share_token' => (string) Str::uuid(),
            'builder_state' => ['v' => 2, 'page' => [], 'blocks' => $bloques],
        ]);
    }

    /** Encabezado numerado con el enunciado + pregunta sin texto, como las plantillas. */
    private function comoLasPlantillas(): Survey
    {
        return $this->publicar([
            ['id' => 'h1', 'kind' => 'number_heading', 'x' => 0, 'y' => 0, 'w' => 654, 'h' => null,
                'props' => ['html' => '¿Cómo calificarías la atención?', 'number' => '01']],
            ['id' => 'q1', 'kind' => 'q_radio', 'x' => 0, 'y' => 80, 'w' => 654, 'h' => null,
                'props' => ['html' => '', 'options' => ['Bien', 'Mal']]],
        ]);
    }

    public function test_the_placeholder_word_is_never_published(): void
    {
        $survey = $this->publicar([
            ['id' => 'q1', 'kind' => 'q_radio', 'x' => 0, 'y' => 0, 'w' => 654, 'h' => null,
                'props' => ['html' => null, 'options' => ['Sí', 'No']]],
        ]);

        $texto = strip_tags($this->get(route('surveys.public.show', $survey->share_token))
            ->assertOk()->getContent());

        $this->assertStringNotContainsString(
            'Pregunta',
            $texto,
            'Se publico el texto de relleno "Pregunta" a quien responde'
        );
    }

    public function test_an_empty_label_element_is_not_rendered(): void
    {
        $html = $this->get(route('surveys.public.show', $this->comoLasPlantillas()->share_token))
            ->assertOk()->getContent();

        // Una <label class="q-label"> sin nada dentro salvo espacios
        $this->assertSame(
            0,
            preg_match_all('/<label class="q-label"[^>]*>\s*<\/label>/', $html),
            'Se dibujo una etiqueta de pregunta vacia'
        );
    }

    /**
     * El grupo tiene que quedar nombrado por el encabezado que lleva el
     * enunciado, no por una etiqueta que no existe.
     */
    public function test_the_option_group_takes_its_name_from_the_heading(): void
    {
        $html = $this->get(route('surveys.public.show', $this->comoLasPlantillas()->share_token))
            ->assertOk()->getContent();

        $this->assertMatchesRegularExpression(
            '/<div role="radiogroup"\s+aria-label="¿Cómo calificarías la atención\?"/u',
            $html,
            'El grupo de opciones se quedo sin nombre accesible'
        );

        // Y ya no apunta a una etiqueta inexistente
        $this->assertStringNotContainsString('aria-labelledby="etq-1"', $html);
    }

    /** Cuando la pregunta si trae texto propio, manda ella y se asocia por id. */
    public function test_a_question_with_its_own_text_still_labels_itself(): void
    {
        $survey = $this->publicar([
            ['id' => 'q1', 'kind' => 'q_radio', 'x' => 0, 'y' => 0, 'w' => 654, 'h' => null,
                'props' => ['html' => '¿Tu color favorito?', 'options' => ['Rojo', 'Azul']]],
        ]);

        $html = $this->get(route('surveys.public.show', $survey->share_token))
            ->assertOk()->getContent();

        $this->assertStringContainsString('aria-labelledby="etq-0"', $html);
        $this->assertStringContainsString('¿Tu color favorito?', $html);
    }

    /**
     * Un bloque sin alto declarado no puede heredar una constante: 120px era
     * un numero arbitrario que en modo flujo metia hasta 87px de aire vacio
     * bajo cada bloque y dejaba la pagina sin jerarquia.
     */
    public function test_a_block_without_a_declared_height_gets_no_invented_one(): void
    {
        $survey = $this->publicar([
            ['id' => 'b1', 'kind' => 'badge', 'x' => 0, 'y' => 0, 'w' => 200, 'h' => null,
                'props' => ['html' => 'CLIENTES']],
        ]);

        $html = $this->get(route('surveys.public.show', $survey->share_token))
            ->assertOk()->getContent();

        $this->assertStringNotContainsString('--h: 120px', $html);
    }

    /** Con alto declarado si se respeta: es el diseno del autor. */
    public function test_a_declared_height_is_respected(): void
    {
        $survey = $this->publicar([
            ['id' => 'b1', 'kind' => 'badge', 'x' => 0, 'y' => 0, 'w' => 200, 'h' => 64,
                'props' => ['html' => 'CLIENTES']],
        ]);

        $this->get(route('surveys.public.show', $survey->share_token))
            ->assertOk()
            ->assertSee('--h: 64px', false);
    }

    /**
     * La puntuacion por estrellas se tiene que poder dar sin raton: el input
     * iba con display:none, que lo saca del orden de tabulacion y del arbol
     * de accesibilidad.
     */
    public function test_star_inputs_stay_reachable_by_keyboard(): void
    {
        $survey = $this->publicar([
            ['id' => 'q1', 'kind' => 'q_stars', 'x' => 0, 'y' => 0, 'w' => 654, 'h' => null,
                'props' => ['html' => '¿Qué tal?', 'stars' => 5]],
        ]);

        $html = $this->get(route('surveys.public.show', $survey->share_token))
            ->assertOk()->getContent();

        // Ni un solo input de estrella escondido con display:none
        preg_match_all('/<input[^>]*name="answers\[0\]"[^>]*>/', $html, $inputs);

        $this->assertCount(5, $inputs[0]);

        foreach ($inputs[0] as $input) {
            $this->assertStringNotContainsString('display:none', $input);
            $this->assertStringContainsString('visualmente-oculto', $input);
            $this->assertStringContainsString('aria-label=', $input);
        }
    }
}
