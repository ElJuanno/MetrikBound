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
     * Dentro de una misma pagina, dos bloques no pueden pisarse.
     *
     * Se comparan rectangulos y no solo franjas verticales: desde que las
     * preguntas cortas van en dos columnas, dos bloques comparten altura a
     * proposito y lo unico que importa es que no se solapen de verdad.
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
                for ($a = 0; $a < count($enPagina); $a++) {
                    for ($z = $a + 1; $z < count($enPagina); $z++) {
                        $uno = $enPagina[$a];
                        $otro = $enPagina[$z];

                        $seSolapan =
                            ($uno['x'] ?? 0) < ($otro['x'] ?? 0) + ($otro['w'] ?? 0) - 1 &&
                            ($otro['x'] ?? 0) < ($uno['x'] ?? 0) + ($uno['w'] ?? 0) - 1 &&
                            ($uno['y'] ?? 0) < ($otro['y'] ?? 0) + $this->alto($otro) - 1 &&
                            ($otro['y'] ?? 0) < ($uno['y'] ?? 0) + $this->alto($uno) - 1;

                        if ($seSolapan) {
                            $choques[] = sprintf(
                                '%s p%d: %s (%d,%d %dx%d) pisa %s (%d,%d %dx%d)',
                                $titulo, $pagina,
                                $uno['kind'], $uno['x'], $uno['y'], $uno['w'], $this->alto($uno),
                                $otro['kind'], $otro['x'], $otro['y'], $otro['w'], $this->alto($otro)
                            );
                        }
                    }
                }
            }
        }

        $this->assertSame([], $choques, '
'.implode('
', $choques));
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

    /**
     * Ninguna hoja puede quedarse sin preguntas.
     *
     * El separador y el "Gracias" del final abrian hoja por su cuenta cuando
     * no cabian, y la ultima quedaba al 13% con una linea de agradecimiento.
     * Ahora el cierre se reserva junto a la ultima pregunta.
     */
    public function test_no_page_ends_up_without_questions(): void
    {
        $vacias = [];

        foreach ($this->todas() as $titulo => $bloques) {
            $preguntasPorPagina = [];
            $paginas = [];

            foreach ($bloques as $b) {
                $pagina = $b['props']['page'] ?? 0;
                $paginas[$pagina] = true;

                if (str_starts_with($b['kind'], 'q_')) {
                    $preguntasPorPagina[$pagina] = ($preguntasPorPagina[$pagina] ?? 0) + 1;
                }
            }

            foreach (array_keys($paginas) as $pagina) {
                if (($preguntasPorPagina[$pagina] ?? 0) === 0) {
                    $vacias[] = "$titulo: la pagina $pagina no tiene ninguna pregunta";
                }
            }
        }

        $this->assertSame([], $vacias, '
'.implode('
', $vacias));
    }

    /**
     * Las hojas de una misma plantilla tienen que llevar cantidades
     * parecidas.
     *
     * Llenando de arriba abajo la primera acababa al 89% y la ultima al 39%,
     * y la encuesta se leia como si se hubiera quedado a medias. El umbral
     * mide la diferencia entre la hoja mas llena y la mas vacia, no un
     * minimo: con reparto parejo, que todas vayan al 55% esta bien.
     *
     * No baja de aqui porque las filas son gruesas: una pregunta de cinco
     * opciones ocupa ~350px y no siempre se puede partir mas fino.
     */
    public function test_the_pages_carry_similar_amounts(): void
    {
        $desiguales = [];

        foreach ($this->todas() as $titulo => $bloques) {
            $finPorPagina = [];

            foreach ($bloques as $b) {
                // Las franjas van pegadas al borde y falsearian la medida
                if (in_array($b['kind'], ['header_band', 'footer_band', 'badge'], true)) {
                    continue;
                }

                $pagina = $b['props']['page'] ?? 0;
                $finPorPagina[$pagina] = max(
                    $finPorPagina[$pagina] ?? 0,
                    ($b['y'] ?? 0) + $this->alto($b)
                );
            }

            if (count($finPorPagina) < 2) {
                continue;
            }

            $llenados = array_map(
                fn ($fin) => (int) round($fin / self::ALTO_HOJA * 100),
                $finPorPagina
            );

            $diferencia = max($llenados) - min($llenados);

            if ($diferencia > 30) {
                $desiguales[] = sprintf(
                    '%s: entre la hoja mas llena y la mas vacia hay %d puntos (%s)',
                    $titulo, $diferencia, implode('% ', $llenados).'%'
                );
            }
        }

        $this->assertSame([], $desiguales, '
'.implode('
', $desiguales));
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
