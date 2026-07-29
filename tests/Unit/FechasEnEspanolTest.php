<?php

namespace Tests\Unit;

use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * La interfaz esta en espanol pero config/app.php decia locale 'en', asi que
 * cada fecha relativa salia "1 day ago" en medio de texto en castellano.
 */
class FechasEnEspanolTest extends TestCase
{
    public function test_relative_dates_render_in_spanish(): void
    {
        $this->assertSame('es', config('app.locale'));

        $this->assertSame(
            'hace 1 día',
            Carbon::now()->subDay()->diffForHumans(),
            'diffForHumans sigue en ingles: Carbon no tomo el locale de la app'
        );

        $this->assertSame('hace 2 horas', Carbon::now()->subHours(2)->diffForHumans());
    }

    /** Sin traducciones propias, los mensajes de validacion caen al ingles
     *  en vez de quedar en blanco. */
    public function test_missing_translations_fall_back_instead_of_breaking(): void
    {
        $this->assertSame('en', config('app.fallback_locale'));
        $this->assertNotEmpty(trans('validation.required'));
    }
}
