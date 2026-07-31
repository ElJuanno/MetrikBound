<?php

namespace Tests\Unit;

use App\Support\BlockStyles;
use PHPUnit\Framework\TestCase;

/**
 * props.bg pintaba dos superficies a la vez.
 *
 * En un badge, bg es el color de la pastilla; en un recuadro, el de la
 * tarjeta. Pero el resolver lo ponia ademas en la caja del bloque, asi que la
 * plantilla — que pone bg blanco para que la pastilla resalte sobre la franja
 * verde — dibujaba un rectangulo blanco de 150x63 alrededor de una pastilla
 * de 88x29. En el editor se veia flotando sobre la franja.
 *
 * La caja es el marco; la figura la dibuja el contenido.
 */
class FondoDeLaCajaTest extends TestCase
{
    public function test_a_plain_block_still_paints_its_box(): void
    {
        $this->assertSame(
            'background:#ffffff',
            BlockStyles::boxString(['bg' => '#ffffff'], 'text')
        );
    }

    public function test_the_badge_box_is_not_painted(): void
    {
        $this->assertSame('', BlockStyles::boxString(['bg' => '#ffffff'], 'badge'));
        $this->assertSame('', BlockStyles::boxString(['bg' => '#ffffff'], 'badge_solid'));
    }

    public function test_the_callout_box_is_not_painted(): void
    {
        $this->assertSame('', BlockStyles::boxString(['bg' => '#f8fafc'], 'callout'));
        $this->assertSame('', BlockStyles::boxString(['bg' => '#f8fafc'], 'callout_tip'));
    }

    /** Solo el fondo se excluye: el resto de propiedades sigue yendo a la caja. */
    public function test_only_the_background_is_withheld(): void
    {
        $this->assertSame(
            'border-radius:14px;padding:12px',
            BlockStyles::boxString(['bg' => '#fff', 'radius' => 14, 'padding' => 12], 'badge')
        );
    }

    /** Un degradado tampoco puede colarse por la otra puerta. */
    public function test_a_gradient_does_not_paint_the_badge_box_either(): void
    {
        $props = ['bg' => '#ffffff', 'gradient' => true, 'gradientTo' => '#000000'];

        $this->assertSame('', BlockStyles::boxString($props, 'badge'));
        $this->assertStringContainsString('linear-gradient', BlockStyles::boxString($props, 'text'));
    }

    /** Sin kind se comporta como antes: nada de lo existente cambia. */
    public function test_without_a_kind_nothing_changes(): void
    {
        $this->assertSame(
            'background:#eef2ff',
            BlockStyles::boxString(['bg' => '#eef2ff'])
        );
    }

    /**
     * La plantilla depende de esto: pone bg blanco en el badge para la
     * pastilla, y si la caja lo tomara volveria el rectangulo.
     */
    public function test_the_template_badge_does_not_grow_a_white_rectangle(): void
    {
        $props = [
            'html' => 'CLIENTES',
            'bg' => '#ffffff',
            'color' => '#1f6f5c',
            'badgeVariant' => 'pill',
            'borderColor' => '#ffffff',
            'letterSpacing' => 1,
        ];

        $this->assertStringNotContainsString(
            'background',
            BlockStyles::boxString($props, 'badge'),
            'Volvio el rectangulo blanco alrededor de la pastilla'
        );
    }
}
