<?php

namespace Tests\Feature;

use App\Models\Survey;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * El HTML que escribe el autor no puede ejecutar codigo en quien responde.
 *
 * El autosave acepta el builder_state tal cual y la vista publica renderiza
 * props.html con {!! !!} en diez sitios. Sin limpieza, cualquier autor podia
 * meter un <script> en un bloque de texto y ejecutarlo en el navegador de
 * cada persona que abriera el enlace.
 */
class SeguridadHtmlTest extends TestCase
{
    use RefreshDatabase;

    private function publicarConHtml(string $html): Survey
    {
        $autor = User::factory()->create();

        // Por el camino real: el autosave es la unica via de escritura
        $this->actingAs($autor)->post(route('surveys.store'), ['title' => 'Prueba'])->assertRedirect();
        $survey = Survey::where('user_id', $autor->id)->firstOrFail();

        $this->actingAs($autor)->postJson(route('builder.autosave', $survey), [
            'builder_state' => ['v' => 2, 'page' => null, 'blocks' => [[
                'id' => 'b1', 'kind' => 'text', 'x' => 40, 'y' => 40, 'w' => 500,
                'props' => ['html' => $html, 'page' => 0],
            ]]],
        ])->assertOk();

        $this->actingAs($autor)->post(route('surveys.publish', $survey))->assertRedirect();
        auth()->logout();
        session()->flush();

        return $survey->fresh();
    }

    /**
     * Todo {!! !!} de la vista publica tiene que venir de SafeHtml.
     *
     * Son diez sitios. Anadir el numero once sin limpiar reabre el agujero
     * entero, y no da ningun sintoma hasta que alguien lo aprovecha.
     */
    public function test_every_raw_render_comes_from_the_sanitiser(): void
    {
        $vista = file_get_contents(resource_path('views/surveys/public/show.blade.php'));

        preg_match_all('/\{!!\s*(.+?)\s*!!\}/', $vista, $m);

        $this->assertNotEmpty($m[1], 'No se encontro ningun render crudo');

        // Cada variable de esta lista tiene que venir de SafeHtml::clean en la
        // misma vista: $html es el contenido de los bloques y $gracias el
        // mensaje de cierre que escribe el autor.
        $permitidas = ['$html', '$gracias'];
        $sospechosas = array_values(array_diff(array_unique($m[1]), $permitidas));

        $this->assertSame(
            [],
            $sospechosas,
            'Estos {!! !!} no pasan por SafeHtml:
  '.implode('
  ', $sospechosas)
        );

        // Y cada una tiene que asignarse desde el saneador. Comprobar solo que
        // "SafeHtml::clean(" aparece en el archivo alcanzaba con una variable;
        // con dos, la llamada de $html taparia que $gracias viniera de
        // cualquier lado.
        foreach ($permitidas as $variable) {
            $this->assertMatchesRegularExpression(
                '/'.preg_quote($variable, '/').'\s*=\s*(\\\\App\\\\Support\\\\)?SafeHtml::clean\(/',
                $vista,
                "{$variable} se renderiza crudo pero no se asigna desde SafeHtml::clean"
            );
        }
    }

    public function test_a_script_tag_never_reaches_the_respondent(): void
    {
        $survey = $this->publicarConHtml('<script>document.title="pwned"</script><b>Hola</b>');

        $html = $this->get(route('surveys.public.show', $survey->share_token))
            ->assertOk()
            ->getContent();

        $this->assertStringNotContainsString('<script>document.title', $html,
            'El script del autor llego tal cual al navegador de quien responde');
    }

    public function test_event_handlers_are_stripped(): void
    {
        $survey = $this->publicarConHtml('<b onmouseover="alert(1)">Pasa por aqui</b>');

        $html = $this->get(route('surveys.public.show', $survey->share_token))->getContent();

        $this->assertStringNotContainsString('onmouseover', $html);
        $this->assertStringContainsString('Pasa por aqui', $html, 'El texto tiene que sobrevivir');
    }

    /** El formato legitimo (negrita, cursiva, saltos) se conserva. */
    public function test_basic_formatting_survives(): void
    {
        $survey = $this->publicarConHtml('Con <b>negrita</b>, <i>cursiva</i> y un<br>salto.');

        $html = $this->get(route('surveys.public.show', $survey->share_token))->getContent();

        $this->assertStringContainsString('<b>negrita</b>', $html);
        $this->assertStringContainsString('<i>cursiva</i>', $html);
        $this->assertStringContainsString('<br>salto', $html);
    }

    /**
     * Lo mismo dentro de una pregunta.
     *
     * Habia dos criterios en la misma pagina: seis tipos mostraban el formato
     * y dieciocho lo escapaban, asi que poner negrita en el editor se veia
     * como "<b>" literal en la mitad de los bloques.
     */
    public function test_formatting_works_in_question_labels_too(): void
    {
        $autor = User::factory()->create();

        $this->actingAs($autor)->post(route('surveys.store'), ['title' => 'Con formato'])->assertRedirect();
        $survey = Survey::where('user_id', $autor->id)->firstOrFail();

        $this->actingAs($autor)->postJson(route('builder.autosave', $survey), [
            'builder_state' => ['v' => 2, 'page' => null, 'blocks' => [[
                'id' => 'q1', 'kind' => 'q_radio', 'x' => 40, 'y' => 40, 'w' => 500,
                'props' => ['html' => '¿Cuál es <b>tu</b> preferida?',
                    'options' => ['Una', 'Otra'], 'page' => 0],
            ]]],
        ])->assertOk();

        $this->actingAs($autor)->post(route('surveys.publish', $survey))->assertRedirect();
        auth()->logout();
        session()->flush();

        $this->get(route('surveys.public.show', $survey->fresh()->share_token))
            ->assertOk()
            ->assertSee('<b>tu</b>', false);
    }

    public function test_iframes_and_images_do_not_pass(): void
    {
        $survey = $this->publicarConHtml('<iframe src="https://mal.example"></iframe><img src=x onerror="alert(1)">texto');

        $html = $this->get(route('surveys.public.show', $survey->share_token))->getContent();

        $this->assertStringNotContainsString('<iframe', $html);
        $this->assertStringNotContainsString('onerror', $html);
    }
}
