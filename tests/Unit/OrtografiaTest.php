<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * El texto visible va con su ortografia: tildes y signos de apertura.
 *
 * Habia 83 cadenas sin tilde repartidas por el catalogo de plantillas, las
 * pantallas de acceso y los listados: "Contrasena", "Satisfaccion del
 * cliente", "Como calificarias la atencion recibida?". Ninguna rompe nada,
 * pero juntas hacen que el producto parezca generado en serie. Tambien habia
 * voseo suelto ("Crea tu primera...", "Volve a intentar", "a vos") en un
 * producto que tutea.
 *
 * La lista prohibe formas exactas mal escritas, no palabras: "practica"
 * existe como verbo, "Practica" como sustantivo lleva tilde, y distinguirlas
 * requiere contexto que un test no tiene. Por eso solo entran formas que en
 * este producto siempre estan mal.
 */
class OrtografiaTest extends TestCase
{
    private const VISTAS = __DIR__.'/../../resources/views';

    /** Formas que nunca deberian aparecer en texto visible. */
    private const PROHIBIDAS = [
        'Contrasena', 'contrasena', 'Descripcion', 'Configuracion',
        'Iniciar sesion', 'Olvide mi', 'Todavia', 'todavia no',
        'Aun no', 'aun no', 'podras', 'veras', 'abriras', 'diseno',
        'en linea.', 'ultimos', 'electronico', 'automatica',
        // Voseo en un producto que tutea
        'Creá', 'Volvé', 'escribile', 'a vos', 'Revisá', 'Escribí', 'Probá',
        // Cromo en ingles: el riel decia "Text" al lado de "Preguntas"
        'Text', 'Upload', 'Delete', 'Settings', 'Preview', 'Submit',
    ];

    /** Formas prohibidas dentro de cadenas del catalogo de plantillas. */
    private const PROHIBIDAS_CATALOGO = [
        'Satisfaccion', 'Evaluacion', 'Atencion', 'atencion', 'informacion',
        'Informacion', 'Telefono', 'telefono', 'electronico', 'seleccion',
        'Operacion', 'Administracion', 'Educacion', 'Facturacion', 'tecnico',
        'fisica', 'habitos', 'capacitacion', 'despues', 'Cuentanos', 'Manana',
        'Envio', 'facil', 'Facil', 'Dificil', 'dificil', 'rapido', 'utiles',
        'gustaria', 'decision', 'solucion', 'Recomendarias', 'deberiamos',
        'calificarias', 'cumplio', 'asistiras', 'llego en', 'Numero de',
        'Area ', 'interes', 'lineas', 'Si, perfecto',
        // Pregunta sin signo de apertura: termina en ? pero no empieza con ¿
        "'Que ", "'Como ", "'Donde ", "'Con que ", "'El producto o servicio cumplio",
    ];

    /** El texto que ve la persona: sin estilos, scripts, ecos ni comentarios. */
    private function textoVisible(string $blade): string
    {
        $s = preg_replace('/<style\b.*?<\/style>/s', ' ', $blade);
        $s = preg_replace('/<script\b.*?<\/script>/s', ' ', $s);
        $s = preg_replace('/\{\{--.*?--\}\}/s', ' ', $s);
        $s = preg_replace('/@php.*?@endphp/s', ' ', $s);
        $s = preg_replace('/\{\{.*?\}\}/s', ' ', $s);
        $s = preg_replace('/\{!!.*?!!\}/s', ' ', $s);

        preg_match_all('/>([^<>]+)</', $s, $texto);
        preg_match_all('/(?:placeholder|title|aria-label|alt)="([^"@{]{3,})"/', $s, $attrs);

        return implode(' | ', array_merge($texto[1], $attrs[1]));
    }

    public function test_visible_copy_carries_its_accents(): void
    {
        $fallos = [];

        $iterador = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::VISTAS));

        foreach ($iterador as $archivo) {
            $ruta = $archivo->getPathname();

            if (! str_ends_with($ruta, '.blade.php')) {
                continue;
            }

            $texto = $this->textoVisible(file_get_contents($ruta));

            foreach (self::PROHIBIDAS as $forma) {
                if (preg_match('/(?<![\w\/@.\-])'.preg_quote($forma, '/').'(?![\w\-])/u', $texto)) {
                    $fallos[] = basename($ruta).": «{$forma}»";
                }
            }
        }

        $this->assertSame(
            [],
            $fallos,
            "Texto visible sin tilde o con voseo:\n  ".implode("\n  ", $fallos)
        );
    }

    /**
     * El catalogo de plantillas es la mayor superficie de texto del producto:
     * sus titulos y preguntas aparecen en el selector, en cada encuesta
     * generada, en la pagina publica y en resultados.
     */
    public function test_the_template_catalog_is_well_written(): void
    {
        $fuente = file_get_contents(__DIR__.'/../../app/Support/SurveyTemplates.php');

        // Solo las cadenas, no el codigo
        preg_match_all("/'([^'\n]{3,200})'/u", $fuente, $m);
        $cadenas = implode(' | ', $m[1]);

        $fallos = [];

        foreach (self::PROHIBIDAS_CATALOGO as $forma) {
            if (str_starts_with($forma, "'")) {
                // Pregunta que arranca sin ¿: se busca en la fuente misma
                if (str_contains($fuente, $forma) && str_contains($fuente, rtrim($forma)."?'") === false) {
                    // el cierre exacto varia; alcanza con que arranque asi
                    $fallos[] = "pregunta sin ¿ inicial: {$forma}…";
                }

                continue;
            }

            if (preg_match('/(?<![\w\/@.\-])'.preg_quote($forma, '/').'(?![\w\-])/u', $cadenas)) {
                $fallos[] = "«{$forma}»";
            }
        }

        $this->assertSame(
            [],
            $fallos,
            "El catalogo de plantillas tiene texto mal escrito:\n  ".implode("\n  ", $fallos)
        );
    }

    /** Las etiquetas de la paleta no llevan anglicismos ni tildes perdidas. */
    public function test_palette_labels_are_spanish(): void
    {
        $catalogo = file_get_contents(__DIR__.'/../../resources/js/builder/catalog.js');

        preg_match_all("/label: '([^']+)'/u", $catalogo, $m);
        $this->assertGreaterThan(40, count($m[1]), 'No se pudieron leer las etiquetas');

        $prohibidas = ['Callout', 'Badge', 'Divider', 'Spacer', 'Header', 'Footer',
            'Text', 'Titulo', 'Parrafo', 'Seccion', 'Opcion', 'Linea', 'Telefono'];

        $fallos = [];

        foreach ($m[1] as $etiqueta) {
            foreach ($prohibidas as $mala) {
                // Palabra entera: "Text" no debe encender "Texto"
                if (preg_match('/(?<!\p{L})'.preg_quote($mala, '/').'(?!\p{L})/u', $etiqueta)) {
                    $fallos[] = $etiqueta;
                }
            }
        }

        $this->assertSame([], $fallos, 'Etiquetas de paleta con anglicismo o sin tilde: '.implode(', ', $fallos));
    }

    /**
     * Los textos de ejemplo de los bloques orientan, no confunden.
     *
     * Un bloque recien soltado publicaba "Checkbox múltiple" o "Combo box"
     * como enunciado si nadie lo editaba, y habia voseo en un producto que
     * tutea. El ejemplo es lo primero que la persona lee: tiene que parecer
     * una pregunta, no el nombre del control.
     */
    public function test_block_example_texts_guide_instead_of_confusing(): void
    {
        // config.js trae los defaults y render.js los fallbacks: los dos
        // publican texto si nadie lo edita, asi que se vigilan los dos.
        $ejemplos = file_get_contents(__DIR__.'/../../resources/js/builder/config.js')
            .file_get_contents(__DIR__.'/../../resources/js/builder/render.js');

        $prohibidas = ['Checkbox', 'Combo box', 'del callout', 'Contanos',
            'Adjuntá', 'Valorá', 'Ordená', 'Escribí', 'opción múltiple'];

        $fallos = [];

        foreach ($prohibidas as $mala) {
            if (str_contains($ejemplos, $mala)) {
                $fallos[] = $mala;
            }
        }

        $this->assertSame([], $fallos, 'Textos de ejemplo con jerga o voseo: '.implode(', ', $fallos));
    }

    /** Toda pregunta del catalogo que cierra con ? tiene que abrir con ¿. */
    public function test_every_question_mark_opens_and_closes(): void
    {
        $fuente = file_get_contents(__DIR__.'/../../app/Support/SurveyTemplates.php');

        preg_match_all("/'([^'\n]*\?)'/u", $fuente, $m);

        $fallos = [];

        foreach ($m[1] as $pregunta) {
            if (! str_contains($pregunta, '¿')) {
                $fallos[] = mb_substr($pregunta, 0, 60);
            }
        }

        $this->assertSame(
            [],
            $fallos,
            "Preguntas que cierran con ? sin abrir con ¿:\n  ".implode("\n  ", $fallos)
        );
    }
}
