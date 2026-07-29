<?php

namespace Tests\Unit;

use App\Support\SurveyTemplates;
use PHPUnit\Framework\TestCase;

/**
 * Las plantillas tienen que caber en la hoja.
 *
 * Antes se apilaba todo en una columna y la hoja se estiraba a la altura que
 * hiciera falta: una encuesta de diez preguntas salia como un rollo continuo
 * de tres metros en vez de paginas.
 */
class PlantillasEncajanTest extends TestCase
{
    /** A4 vertical a 96 dpi. */
    private const ALTO_HOJA = 1123;

    private const ANCHO_HOJA = 794;

    /**
     * El alto lo da el generador, no una copia.
     *
     * Tener aqui una segunda tabla de alturas hacia que este archivo pasara
     * aunque la del generador estuviera mal: las dos habria que corregirlas
     * a la vez y nadie se acuerda. La verdad de que estos numeros coinciden
     * con lo que se dibuja se comprueba en el navegador, no aqui.
     */
    private function alto(array $b): int
    {
        return SurveyTemplates::estimatedHeight($b);
    }

    /** @return array<string, array<int, array>> bloques por plantilla */
    private function todas(): array
    {
        $salida = [];

        foreach (SurveyTemplates::catalog() as $plantilla) {
            $salida[$plantilla['title'] ?? 'sin titulo'] = SurveyTemplates::blocks($plantilla);
        }

        return $salida;
    }

    public function test_no_block_falls_off_the_bottom_of_its_page(): void
    {
        $desbordes = [];

        foreach ($this->todas() as $titulo => $bloques) {
            foreach ($bloques as $b) {
                $fin = ($b['y'] ?? 0) + $this->alto($b);

                if ($fin > self::ALTO_HOJA) {
                    $desbordes[] = sprintf(
                        '%s: %s termina en %dpx (la hoja mide %d)',
                        $titulo, $b['kind'], $fin, self::ALTO_HOJA
                    );
                }
            }
        }

        $this->assertSame([], $desbordes, "\n".implode("\n", $desbordes));
    }

    public function test_no_block_falls_off_the_side(): void
    {
        $desbordes = [];

        foreach ($this->todas() as $titulo => $bloques) {
            foreach ($bloques as $b) {
                $fin = ($b['x'] ?? 0) + ($b['w'] ?? 0);

                if ($fin > self::ANCHO_HOJA || ($b['x'] ?? 0) < 0) {
                    $desbordes[] = "$titulo: {$b['kind']} llega a {$fin}px de ancho";
                }
            }
        }

        $this->assertSame([], $desbordes, "\n".implode("\n", $desbordes));
    }

    /**
     * Dentro de una misma pagina, dos bloques no pueden ocupar la misma franja
     * vertical: es lo que hacia que una pregunta tapara a la siguiente.
     */
    public function test_blocks_on_the_same_page_do_not_overlap(): void
    {
        $choques = [];

        foreach ($this->todas() as $titulo => $bloques) {
            $porPagina = [];

            foreach ($bloques as $b) {
                // Las franjas de cabecera y pie ocupan el ancho completo a
                // proposito y viven fuera del flujo de contenido
                if (in_array($b['kind'], ['header_band', 'footer_band', 'badge'], true)) {
                    continue;
                }

                $porPagina[$b['props']['page'] ?? 0][] = $b;
            }

            foreach ($porPagina as $pagina => $enPagina) {
                usort($enPagina, fn ($a, $b) => ($a['y'] ?? 0) <=> ($b['y'] ?? 0));

                for ($i = 0; $i < count($enPagina) - 1; $i++) {
                    $fin = ($enPagina[$i]['y'] ?? 0) + $this->alto($enPagina[$i]);
                    $siguiente = $enPagina[$i + 1]['y'] ?? 0;

                    if ($fin > $siguiente + 1) {
                        $choques[] = sprintf(
                            '%s p%d: %s termina en %d y %s empieza en %d',
                            $titulo, $pagina, $enPagina[$i]['kind'], $fin,
                            $enPagina[$i + 1]['kind'], $siguiente
                        );
                    }
                }
            }
        }

        $this->assertSame([], $choques, "\n".implode("\n", $choques));
    }

    /**
     * Una pregunta y su enunciado numerado van juntos.
     *
     * Partirlos dejaria "03 ¿Que mejorarias?" al pie de una hoja y sus
     * opciones al principio de la siguiente.
     */
    public function test_a_question_never_gets_split_from_its_heading(): void
    {
        $partidas = [];

        foreach ($this->todas() as $titulo => $bloques) {
            foreach ($bloques as $i => $b) {
                if ($b['kind'] !== 'number_heading') {
                    continue;
                }

                $siguiente = $bloques[$i + 1] ?? null;

                if ($siguiente && ($siguiente['props']['page'] ?? 0) !== ($b['props']['page'] ?? 0)) {
                    $partidas[] = "$titulo: el enunciado y su pregunta quedaron en paginas distintas";
                }
            }
        }

        $this->assertSame([], $partidas, "\n".implode("\n", $partidas));
    }

    /** Todo bloque lleva su pagina, o el editor lo pone en la primera. */
    public function test_every_block_declares_its_page(): void
    {
        foreach ($this->todas() as $titulo => $bloques) {
            foreach ($bloques as $b) {
                $this->assertArrayHasKey('page', $b['props'], "$titulo: {$b['kind']} sin pagina");
                $this->assertIsInt($b['props']['page']);
            }
        }
    }

    /**
     * Ninguna hoja puede contener solo la franja del pie.
     *
     * Pasaba cuando el cierre saltaba de pagina: la ultima quedaba con una
     * banda de color y nada mas, que es lo que se ve como error de armado.
     */
    public function test_no_page_holds_only_the_footer(): void
    {
        $sueltas = [];

        foreach ($this->todas() as $titulo => $bloques) {
            $porPagina = [];

            foreach ($bloques as $b) {
                $porPagina[$b['props']['page'] ?? 0][] = $b['kind'];
            }

            foreach ($porPagina as $pagina => $kinds) {
                if (count($kinds) === 1 && $kinds[0] === 'footer_band') {
                    $sueltas[] = "$titulo: la pagina $pagina solo tiene el pie";
                }
            }
        }

        $this->assertSame([], $sueltas, '
'.implode('
', $sueltas));
    }

    /** La hoja se queda en A4: ya no se estira para que entre todo. */
    public function test_the_sheet_stays_a4(): void
    {
        foreach ($this->todas() as $titulo => $bloques) {
            $page = SurveyTemplates::defaultPage('#ffffff', $bloques);

            $this->assertSame('a4', $page['preset'], "$titulo estira la hoja en vez de paginar");
            $this->assertSame(297, $page['h']);
        }
    }
}
