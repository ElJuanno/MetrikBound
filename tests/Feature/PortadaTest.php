<?php

namespace Tests\Feature;

use App\Http\Controllers\SurveyController;
use Tests\TestCase;

/**
 * La portada enseña el producto y no inventa nada.
 *
 * Decia "10 plantillas" cuando habia 11 y "45 tipos de bloque" cuando la
 * paleta tiene 52, traia cifras de ejemplo presentadas como datos
 * ("128 respuestas", "77% de quienes abrieron", un anillo de "75%" que no
 * cuadraba con sus propias marcas), un "Probar" que no llevaba a ninguna
 * parte, y voseo ("Posicionás", "Exportás") en un producto que tutea.
 *
 * Tambien fija la regla de oro del movimiento: sin JS o con menos
 * movimiento pedido, la pagina se ve entera y quieta.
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

    /**
     * El bloque "Portada" de app.css como reglas [contexto, selector,
     * declaraciones], contando llaves: con una expresion regular, un
     *
     * @supports anidado cerraba el @media antes de tiempo.
     *
     * @return array<int, array{0: string, 1: string, 2: string}>
     */
    private function reglasDeLaPortada(): array
    {
        $css = file_get_contents(resource_path('css/app.css'));
        $css = substr($css, strpos($css, "Portada.\n"));

        // Solo la portada: lo que viene detras (las pantallas de acceso) tiene
        // sus propias reglas y su propio test.
        $fin = strpos($css, 'Pantallas de acceso:');
        if ($fin !== false) {
            $css = substr($css, 0, strrpos(substr($css, 0, $fin), '/*'));
        }
        $css = preg_replace('#/\*.*?\*/#s', '', substr($css, strpos($css, '*/') + 2));

        return $this->reglas($css);
    }

    private function reglas(string $css, string $contexto = ''): array
    {
        $reglas = [];
        $i = 0;
        while (($abre = strpos($css, '{', $i)) !== false) {
            $nivel = 1;
            $j = $abre + 1;
            while ($j < strlen($css) && $nivel > 0) {
                $nivel += $css[$j] === '{' ? 1 : ($css[$j] === '}' ? -1 : 0);
                $j++;
            }
            $cabecera = trim(preg_replace('/^.*[;}]/s', '', substr($css, $i, $abre - $i)));
            $cuerpo = substr($css, $abre + 1, $j - $abre - 2);
            if (str_starts_with($cabecera, '@')) {
                $reglas = array_merge($reglas, $this->reglas($cuerpo, trim($contexto.' '.$cabecera)));
            } else {
                $reglas[] = [$contexto, $cabecera, $cuerpo];
            }
            $i = $j;
        }

        return $reglas;
    }

    /**
     * Toda animacion y toda transicion de la portada tiene su version
     * quieta, y los estados intermedios del guion (que solo escribe
     * portada.js) tampoco existen con menos movimiento. Vigila tambien
     * mbTirador, el latido del logo que reutilizan los tiradores del hero.
     */
    public function test_landing_motion_respects_reduced_motion(): void
    {
        $reglas = $this->reglasDeLaPortada();
        $animadas = 0;

        foreach ($reglas as [$contexto, $selector, $cuerpo]) {
            if (str_contains($contexto, '@keyframes')) {
                continue;
            }

            $mueve = preg_match('/(^|;|\s)(animation|transition)(-[a-z-]+)?\s*:(?!\s*none)/', $cuerpo);
            $esDelGuion = preg_match('/\[data-guion\]|\.anima\b|\.autoavance\b/', $selector);

            if ($mueve || $esDelGuion) {
                $animadas++;
                $this->assertStringContainsString(
                    'prefers-reduced-motion: no-preference',
                    $contexto,
                    "«{$selector}» se mueve aunque se haya pedido menos movimiento"
                );
            }
        }

        $this->assertGreaterThan(10, $animadas, 'No se encontro el movimiento de la portada: ¿cambio el bloque de app.css?');
        $this->assertMatchesRegularExpression('/animation:\s*mbTirador/', implode("\n", array_column($reglas, 2)));
    }

    /**
     * Sin JS la portada se ve entera: el HTML servido es el ultimo fotograma
     * del guion, y nada espera a un evento para dejarse ver.
     */
    public function test_the_served_html_is_the_final_frame(): void
    {
        $html = $this->get(route('welcome'))->getContent();

        $this->assertStringContainsString('data-portada-guion', $html);
        $this->assertDoesNotMatchRegularExpression('/data-estado=/', $html, 'El editor no puede servirse a mitad del guion');
        $this->assertStringContainsString('Que los envíos lleguen antes.', $html);
        $this->assertStringContainsString('>Guardado<', $html);
        foreach (['es-pestanas', 'autoavance', 'en-pausa', 'por-ver', ' anima', 'odo-parte'] as $clase) {
            $this->assertStringNotContainsString($clase, $html, "«{$clase}» la pone el JS, no la vista");
        }

        // Lo que oculta paneles o tramos del guion cuelga de una clase o un
        // atributo que solo pone el JS.
        foreach ($this->reglasDeLaPortada() as [$contexto, $selector, $cuerpo]) {
            if (str_contains($contexto, '@keyframes') || ! preg_match('/opacity:\s*0\s*(;|$)|visibility:\s*hidden/', trim($cuerpo))) {
                continue;
            }
            // Las comas de dentro de :is() no separan selectores
            foreach (preg_split('/,(?![^(]*\))/', $selector) as $uno) {
                // El cursor, la guia y el punto del autosave son adornos del
                // guion, no contenido: sin guion no tienen nada que decir.
                if (preg_match('/\.portada-(cursor|guia-v)$|\.portada-estado i$/', trim($uno))) {
                    continue;
                }
                $this->assertMatchesRegularExpression('/\.es-pestanas|\[data-guion\]/', $uno, "«{$uno}» oculta contenido sin que el JS lo haya pedido");
            }
        }
    }

    /**
     * Las unicas cifras que se animan son las del catalogo. Las del ejemplo
     * de examen se leen como la nota de ESA entrega y cuadran con la
     * plantilla.
     */
    public function test_example_figures_are_not_presented_as_data(): void
    {
        $html = $this->get(route('welcome'))->getContent();
        $texto = $this->texto();

        $this->assertStringNotContainsString('data-hasta', $html);
        $this->assertStringNotContainsString('class="cuenta', $html);
        $this->assertSame(2, substr_count($html, 'portada-odometro'));
        $this->assertStringNotContainsString('77%', $texto);
        $this->assertStringNotContainsString('75%', $texto);

        // La entrega de ejemplo: todo bien menos la desplegable, y el texto
        // libre por corregir. La cuenta sale de la plantilla.
        $examen = SurveyController::availableTemplates()['examen_conocimientos'];
        $puntos = fn ($q) => (int) ($q['points'] ?? 0);
        $total = array_sum(array_map($puntos, $examen['questions']));
        $fallada = collect($examen['questions'])->firstWhere('kind', 'q_select');
        $pendiente = collect($examen['questions'])->firstWhere('kind', 'q_text');
        $nota = $total - $puntos($fallada) - $puntos($pendiente);

        $this->assertStringContainsString("{$nota} / {$total} pts", $texto);
        $this->assertStringContainsString($fallada['label'], $texto);
        $this->assertStringContainsString($pendiente['label'], $texto);
    }

    /** Nada de cinta infinita: cada plantilla aparece una vez. */
    public function test_templates_are_not_duplicated(): void
    {
        $html = $this->get(route('welcome'))->getContent();

        $this->assertStringNotContainsString('data-copia', $html);
        $this->assertStringNotContainsString('portada-cinta', $html);

        preg_match('/<section id="plantillas".*?<\/section>/s', $html, $m);
        foreach (array_slice(SurveyController::availableTemplates(), 0, 4) as $t) {
            $this->assertSame(1, substr_count($m[0], '>'.e($t['title']).'<'), "«{$t['title']}» no aparece una sola vez");
        }
    }

    /**
     * El titular sube por lineas, no palabra a palabra, y es texto normal:
     * se lee entero, una vez, sin copia para el lector de pantalla.
     */
    public function test_the_title_reads_as_one_sentence(): void
    {
        $html = $this->get(route('welcome'))->getContent();

        preg_match('/<h1[^>]*>(.*?)<\/h1>/s', $html, $h1);
        $this->assertNotEmpty($h1);

        $leido = trim(preg_replace('/\s+/u', ' ', strip_tags($h1[1])));
        $this->assertSame('Encuestas y exámenes que no parecen formularios.', $leido);
        $this->assertStringNotContainsString('sr-only', $h1[1]);
        $this->assertStringNotContainsString('portada-palabra', $html);
        // El unico aria-hidden del titular es el trazo del subrayado
        $this->assertSame(1, substr_count($h1[1], 'aria-hidden'));
        $this->assertStringContainsString('<svg class="portada-subraya"', $h1[1]);
    }

    /** Sin JS las pestanas son anclas a escenas que estan en la pagina. */
    public function test_steps_work_as_anchors_without_js(): void
    {
        $html = $this->get(route('welcome'))->getContent();

        foreach (['paso-disena' => 'Diseña.', 'paso-califica' => 'Califica.', 'paso-entiende' => 'Entiende.'] as $id => $palabra) {
            $this->assertStringContainsString('<a href="#'.$id.'" class="portada-pestana">'.$palabra.'</a>', $html);
            $this->assertStringContainsString('id="'.$id.'"', $html);
        }
    }
}
