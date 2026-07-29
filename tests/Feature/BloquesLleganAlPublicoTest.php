<?php

namespace Tests\Feature;

use App\Models\Survey;
use App\Models\User;
use App\Support\SurveyTemplates;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Un bloque que se dibuja en el editor y no en la vista publica desaparece
 * sin avisar: el autor lo ve en su lienzo, lo publica, y quien responde
 * recibe una pagina a la que le faltan titulos, avisos y numeracion.
 *
 * La cadena de @if($kind === ...) de show.blade.php no tiene rama por
 * defecto, asi que un tipo que no esta contemplado no da error: no pinta
 * nada. Esa es exactamente la forma en que esto paso inadvertido.
 */
class BloquesLleganAlPublicoTest extends TestCase
{
    use RefreshDatabase;

    /** Tipos que a proposito no se muestran a quien responde. */
    private const SOLO_EDITOR = [
        // Es espacio en blanco: no dibujar nada es lo que hace
        'spacer',
        // Sin imagen cargada no hay nada que mostrar; el marco vacio del
        // editor es una ayuda de edicion, no contenido
        'img',
    ];

    private function publicar(array $blocks): Survey
    {
        return Survey::create([
            'user_id' => User::factory()->create()->id,
            'title' => 'Prueba de tipos',
            'status' => 'published',
            'response_mode' => 'anonymous',
            'allow_multiple_responses' => true,
            'is_public' => true,
            'visibility' => 'public',
            'builder_state' => ['v' => 2, 'page' => null, 'blocks' => $blocks],
        ]);
    }

    /**
     * @return array<int, string> los kinds que usa alguna plantilla del servidor
     */
    private function kindsDeLasPlantillas(): array
    {
        $kinds = [];

        foreach (SurveyTemplates::catalog() as $plantilla) {
            foreach (SurveyTemplates::blocks($plantilla) as $bloque) {
                $kinds[] = $bloque['kind'];
            }
        }

        return array_values(array_unique($kinds));
    }

    /**
     * Cada tipo que una plantilla puede producir tiene que dejar rastro en el
     * HTML publico.
     */
    public function test_every_kind_a_template_produces_renders_for_respondents(): void
    {
        $perdidos = [];

        foreach ($this->kindsDeLasPlantillas() as $kind) {
            if (in_array($kind, self::SOLO_EDITOR, true)) {
                continue;
            }

            // Texto unico por tipo: si aparece, el bloque se dibujo
            $marca = 'MARCA'.strtoupper(str_replace('_', '', $kind));

            $encuesta = $this->publicar([[
                'id' => 'b-'.$kind,
                'kind' => $kind,
                'x' => 20, 'y' => 20, 'w' => 400, 'h' => 80,
                'props' => [
                    'html' => $marca,
                    'text' => $marca,
                    'label' => $marca,
                    'title' => $marca,
                    'options' => [$marca],
                    'items' => [$marca],
                ],
            ]]);

            $html = $this->get(route('surveys.public.show', $encuesta->share_token))
                ->assertOk()
                ->getContent();

            // No alcanza con buscar la marca: un separador o un espaciador no
            // llevan texto y darian falso positivo. Lo que se comprueba es que
            // la envoltura del bloque haya salido con algo adentro.
            if (! $this->dibujaAlgo($html, 'b-'.$kind)) {
                $perdidos[] = $kind;
            }
        }

        $this->assertSame(
            [],
            $perdidos,
            "Estos tipos se dibujan en el editor y no llegan a quien responde:\n  ".
            implode("\n  ", $perdidos)
        );
    }

    /** El bloque salio al HTML y su envoltura no quedo vacia. */
    private function dibujaAlgo(string $html, string $blockId): bool
    {
        $doc = new \DOMDocument;
        libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="utf-8" ?>'.$html);
        libxml_clear_errors();

        $nodos = (new \DOMXPath($doc))->query("//*[@data-block-id='".$blockId."']");

        if (! $nodos || $nodos->length === 0) {
            return false;
        }

        // Los hijos del nodo, en vez de recortar el HTML con una expresion
        // regular: un solo elemento vacio ya cuenta como dibujado.
        foreach ($nodos->item(0)->childNodes as $hijo) {
            if ($hijo->nodeType === XML_ELEMENT_NODE) {
                return true;
            }

            if ($hijo->nodeType === XML_TEXT_NODE && trim($hijo->textContent) !== '') {
                return true;
            }
        }

        return false;
    }

    /**
     * Y lo mismo para todo el catalogo de la paleta, no solo lo que usan las
     * plantillas: cualquier bloque que el autor pueda arrastrar tiene que
     * llegar a quien responde.
     */
    public function test_every_kind_in_the_palette_renders_for_respondents(): void
    {
        $catalogo = file_get_contents(__DIR__.'/../../resources/js/builder/catalog.js');
        preg_match_all("/kind:\s*'([a-z0-9_]+)'/", $catalogo, $m);

        $kinds = array_values(array_unique($m[1]));
        $this->assertGreaterThan(30, count($kinds), 'No se pudo leer el catalogo de la paleta');

        $perdidos = [];

        foreach ($kinds as $kind) {
            if (in_array($kind, self::SOLO_EDITOR, true)) {
                continue;
            }

            $marca = 'MARCA'.strtoupper(str_replace('_', '', $kind));

            $encuesta = $this->publicar([[
                'id' => 'b-'.$kind,
                'kind' => $kind,
                'x' => 20, 'y' => 20, 'w' => 400, 'h' => 80,
                'props' => [
                    'html' => $marca, 'text' => $marca, 'label' => $marca,
                    'title' => $marca, 'options' => [$marca], 'items' => [$marca],
                ],
            ]]);

            $html = $this->get(route('surveys.public.show', $encuesta->share_token))
                ->assertOk()
                ->getContent();

            if (! $this->dibujaAlgo($html, 'b-'.$kind)) {
                $perdidos[] = $kind;
            }
        }

        $this->assertSame(
            [],
            $perdidos,
            'Estos tipos estan en la paleta y no llegan a quien responde:
  '.
            implode('
  ', $perdidos)
        );
    }

    /**
     * El texto de la pregunta es lo minimo: sin el, la persona ve opciones
     * sueltas y no sabe que se le esta preguntando.
     */
    public function test_the_question_text_reaches_the_respondent(): void
    {
        $encuesta = $this->publicar([[
            'id' => 'q1',
            'kind' => 'q_radio',
            'x' => 20, 'y' => 20, 'w' => 400, 'h' => 200,
            'props' => [
                'html' => 'Como calificarias la calidad del producto?',
                'options' => ['Excelente', 'Mala'],
            ],
        ]]);

        $this->get(route('surveys.public.show', $encuesta->share_token))
            ->assertOk()
            ->assertSee('Como calificarias la calidad del producto?', false)
            ->assertSee('Excelente', false);
    }
}
