<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Reglas del editor que se rompieron una vez y no deberian volver.
 */
class BuilderLayoutTest extends TestCase
{
    private function builderCss(): string
    {
        return file_get_contents(__DIR__.'/../../resources/css/builder.css');
    }

    /**
     * El inspector tiene que poder alcanzarse en cualquier ancho.
     *
     * Estaba en display:none por debajo de 1360px: seleccionabas un bloque y
     * no habia ninguna forma de editarlo. En un portatil de 1366, o con la
     * ventana sin maximizar, el editor quedaba inservible.
     */
    public function test_the_inspector_is_never_removed_by_a_media_query(): void
    {
        $css = $this->builderCss();

        // Bloque de reglas de .rightPanel dentro de cualquier @media
        preg_match_all('/\.rightPanel\s*\{([^}]*)\}/', $css, $m);

        $this->assertNotEmpty($m[1], 'No se encontro ninguna regla de .rightPanel');

        foreach ($m[1] as $cuerpo) {
            $this->assertStringNotContainsString(
                'display:none',
                str_replace(' ', '', $cuerpo),
                '.rightPanel no puede ocultarse: sin el no hay forma de editar un bloque'
            );
        }
    }

    /** Los hijos de .row2 deben poder encogerse o desbordan el panel. */
    public function test_the_two_column_rows_can_shrink(): void
    {
        $this->assertMatchesRegularExpression(
            '/\.row2\s*>\s*\*\s*\{[^}]*min-width\s*:\s*0/',
            $this->builderCss(),
            'Sin min-width:0 los hijos de .row2 conservan min-width:auto y se salen del panel'
        );
    }

    /**
     * El alto de un bloque es un minimo, no una caja fija.
     *
     * Con height fijo, una pregunta cuyo contenido no entraba se dibujaba
     * encima de la siguiente, tambien en la pagina que ve quien responde.
     */
    public function test_public_blocks_use_min_height(): void
    {
        $vista = file_get_contents(__DIR__.'/../../resources/views/surveys/public/show.blade.php');

        preg_match('/\.s-block\s*\{([^}]*)\}/', $vista, $m);
        $this->assertNotEmpty($m, 'No se encontro la regla .s-block');

        $reglas = str_replace(' ', '', $m[1]);

        $this->assertStringContainsString('min-height:var(--h', $reglas);
        $this->assertStringNotContainsString('height:var(--h', str_replace('min-height:var(--h', '', $reglas));
    }

    /**
     * Las secciones del inspector recuerdan si quedaron plegadas.
     *
     * La clave es data-grupo y no el titulo visible: renombrar una cabecera
     * no debe perder la preferencia guardada.
     */
    public function test_inspector_groups_remember_their_state(): void
    {
        $blade = file_get_contents(__DIR__.'/../../resources/views/builder/edit.blade.php');

        foreach (['texto', 'aspecto', 'examen', 'bloque'] as $grupo) {
            $this->assertStringContainsString(
                'data-grupo="'.$grupo.'"',
                $blade,
                "La seccion '$grupo' perdio su clave estable"
            );
        }

        $js = file_get_contents(__DIR__.'/../../resources/js/builder/main.js');

        $this->assertStringContainsString(
            'builder_grupos_cerrados',
            $js,
            'main.js ya no persiste el plegado del inspector'
        );
    }

    /** La miniatura de la paleta no puede fijar su caja ya escalada. */
    public function test_the_thumbnail_stage_is_sized_before_scaling(): void
    {
        $js = file_get_contents(__DIR__.'/../../resources/js/builder/main.js');

        // transform no afecta al layout: poner la caja ya escalada la encoge
        // dos veces y el texto se sale de ella
        $this->assertStringNotContainsString('stage.style.width = `${w * scale}px`', $js);
        $this->assertStringContainsString('stage.style.width = `${w}px`', $js);
    }
}
