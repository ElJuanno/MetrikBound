<?php

namespace Tests\Feature;

use App\Http\Controllers\SurveyController;
use Tests\TestCase;

/**
 * La portada enseña el producto y no inventa nada.
 *
 * Decia "10 plantillas" cuando habia 11 y "45 tipos de bloque" cuando la
 * paleta tiene 52, traia cifras de ejemplo presentadas como datos
 * ("128 respuestas"), un "Probar" que no llevaba a ninguna parte, y voseo
 * ("Posicionás", "Exportás") en un producto que tutea. Su hero decia "una
 * encuesta que no parece un formulario" al lado de un formulario.
 */
class PortadaTest extends TestCase
{
    private function texto(): string
    {
        $html = $this->get(route('welcome'))->assertOk()->getContent();

        return preg_replace('/\s+/u', ' ', strip_tags($html));
    }

    public function test_the_counts_come_from_the_product(): void
    {
        $plantillas = count(SurveyController::availableTemplates());
        $bloques = substr_count(file_get_contents(resource_path('js/builder/catalog.js')), '{ kind: ');

        $texto = $this->texto();

        $this->assertStringContainsString("{$plantillas} plantillas listas", $texto);
        $this->assertStringContainsString("{$bloques} tipos de bloque", $texto);
    }

    public function test_it_shows_the_editor_not_a_form(): void
    {
        $html = $this->get(route('welcome'))->getContent();

        $this->assertStringContainsString('portada-editor', $html);
        $this->assertStringContainsString('portada-regla', $html);
        $this->assertStringContainsString('portada-seleccion', $html);
    }

    public function test_every_template_card_is_a_link(): void
    {
        $html = $this->get(route('welcome'))->getContent();

        preg_match('/<section id="plantillas".*?<\/section>/s', $html, $m);

        $this->assertNotEmpty($m);
        $this->assertSame(0, preg_match_all('/<article/', $m[0]), 'Las tarjetas de plantilla tienen que ser enlaces, no articulos mudos');
        $this->assertGreaterThanOrEqual(3, preg_match_all('/<a href="[^"]+" class="card/', $m[0]));
    }

    public function test_it_speaks_tu_and_writes_accents(): void
    {
        $texto = $this->texto();

        foreach (['Posicionás', 'Exportás', 'compartís', 'Satisfaccion', 'deberiamos', 'Que tan'] as $mal) {
            $this->assertStringNotContainsString($mal, $texto);
        }
    }

    /** Cada ancla deja su titulo a la vista por debajo de la cabecera fija. */
    public function test_anchored_sections_clear_the_sticky_header(): void
    {
        $html = $this->get(route('welcome'))->getContent();

        foreach (['como-funciona', 'plantillas'] as $id) {
            $this->assertMatchesRegularExpression('/<section id="'.$id.'" class="[^"]*scroll-mt-/', $html);
        }
    }

    /** Toda animacion de la portada tiene su version quieta. */
    public function test_landing_motion_respects_reduced_motion(): void
    {
        $css = file_get_contents(resource_path('css/app.css'));

        preg_match_all('/animation:\s*portada-[a-z-]+/', $css, $animaciones);
        $this->assertNotEmpty($animaciones[0]);

        // Todas viven dentro de un bloque prefers-reduced-motion: no-preference
        $fuera = preg_replace('/@media \(prefers-reduced-motion: no-preference\) \{.*?\n\}/s', '', $css);
        $this->assertSame(0, preg_match('/animation:\s*portada-/', $fuera), 'Hay una animacion de la portada que no se apaga con menos movimiento');
    }

    /**
     * La cinta de plantillas duplica sus tarjetas para cerrar el bucle. La
     * copia no puede leerse ni recibir el foco: seria cada plantilla dos veces.
     */
    public function test_the_ribbon_copy_is_hidden_from_assistive_tech(): void
    {
        $html = $this->get(route('welcome'))->getContent();

        $copias = preg_match_all('/<a [^>]*data-copia[^>]*>/', $html, $m);

        $this->assertSame(count(SurveyController::availableTemplates()), $copias);

        foreach ($m[0] as $a) {
            $this->assertStringContainsString('aria-hidden="true"', $a);
            $this->assertStringContainsString('tabindex="-1"', $a);
        }
    }

    /** El titular animado palabra a palabra se lee entero, una vez. */
    public function test_the_word_by_word_title_reads_as_one_sentence(): void
    {
        $html = $this->get(route('welcome'))->getContent();

        $this->assertStringContainsString('<span class="sr-only">Una encuesta que no parece un formulario.</span>', $html);
        $this->assertSame(7, preg_match_all('/class="portada-palabra"[^>]*aria-hidden="true"/', $html));
    }
}
