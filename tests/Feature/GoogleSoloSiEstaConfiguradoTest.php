<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * El boton de Google solo aparece si Google esta configurado.
 *
 * Sin GOOGLE_CLIENT_ID la redireccion sale hacia Google sin client_id y Google
 * contesta con un error 400. La portada, entrar y crear cuenta ofrecian el
 * boton igual, asi que mandaban a quien lo pulsaba a una pagina de error.
 */
class GoogleSoloSiEstaConfiguradoTest extends TestCase
{
    public function test_without_credentials_no_page_offers_google(): void
    {
        config(['services.google.client_id' => null]);

        foreach (['welcome', 'login', 'register'] as $ruta) {
            $this->get(route($ruta))->assertOk()->assertDontSee(route('auth.google'), false);
        }
    }

    public function test_with_credentials_every_page_offers_it(): void
    {
        config(['services.google.client_id' => 'id-de-prueba']);

        foreach (['welcome', 'login', 'register'] as $ruta) {
            $this->get(route($ruta))->assertOk()->assertSee(route('auth.google'), false);
        }
    }
}
