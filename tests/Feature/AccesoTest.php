<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Las seis pantallas de acceso comparten una plantilla y se comportan igual.
 *
 * Eran dos diseños a la vez (entrar y crear cuenta por un lado, las cuatro de
 * Breeze tal cual por otro), con los errores amontonados arriba sin decir de
 * que campo eran, sin autocomplete para los gestores de contraseñas, y con
 * «workspace» y «Minimo» en el texto.
 */
class AccesoTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, string> */
    private function pantallas(): array
    {
        $user = User::factory()->unverified()->create();

        return [
            'entrar' => $this->get(route('login'))->assertOk()->getContent(),
            'crear cuenta' => $this->get(route('register'))->assertOk()->getContent(),
            'olvide' => $this->get(route('password.request'))->assertOk()->getContent(),
            'restablecer' => $this->get(route('password.reset', ['token' => 'x', 'email' => 'a@b.c']))->assertOk()->getContent(),
            'verificar' => $this->actingAs($user)->get(route('verification.notice'))->assertOk()->getContent(),
            'confirmar' => $this->actingAs($user)->get(route('password.confirm'))->assertOk()->getContent(),
        ];
    }

    public function test_all_six_share_the_same_layout(): void
    {
        foreach ($this->pantallas() as $nombre => $html) {
            $this->assertStringContainsString('acceso-mesa', $html, "{$nombre} no usa la plantilla de acceso");
            $this->assertStringContainsString('class="portada-linea"', $html, "{$nombre} no usa el titular de la portada");
        }
    }

    /**
     * Cada puerta cuenta una cosa distinta: entrar enseña lo que paso
     * mientras no estabas, crear cuenta una hoja que se arma sola en menos de
     * dos minutos, y las demas el editor.
     */
    public function test_login_and_register_have_their_own_scene(): void
    {
        $p = $this->pantallas();

        $this->assertStringContainsString('escena-aviso', $p['entrar']);
        $this->assertStringNotContainsString('data-portada-guion', $p['entrar']);

        $this->assertStringContainsString('escena-reloj', $p['crear cuenta']);
        $this->assertStringContainsString('escena-sello', $p['crear cuenta']);
        $this->assertStringNotContainsString('data-portada-guion', $p['crear cuenta']);

        foreach (['olvide', 'restablecer', 'verificar', 'confirmar'] as $nombre) {
            $this->assertStringContainsString('data-portada-guion', $p[$nombre], "{$nombre} deberia llevar el editor");
        }
    }

    /**
     * Sin animar se ve el ultimo fotograma: la respuesta ya llegada y la hoja
     * ya publicada. Todas las animaciones de las escenas viven dentro de
     * prefers-reduced-motion: no-preference.
     */
    public function test_scene_motion_respects_reduced_motion(): void
    {
        $css = file_get_contents(resource_path('css/app.css'));

        preg_match_all('/animation:\s*escena-[a-z0-9-]+/', $css, $todas);
        $this->assertGreaterThanOrEqual(10, count($todas[0]));

        $fuera = preg_replace('/@media \(prefers-reduced-motion: no-preference\) \{.*?
\}/s', '', $css);
        $this->assertSame(0, preg_match('/animation:\s*escena-/', $fuera), 'Una animacion de escena no se apaga con menos movimiento');

        // El reloj parado marca 1:58 y el digito parado marca el 11
        $this->assertMatchesRegularExpression('/\.escena-reloj > span \{[^}]*translateY\(-5em\)/', $css);
        $this->assertMatchesRegularExpression('/\.escena-digito > span \{[^}]*translateY\(-1em\)/', $css);
    }

    /** Sin autocomplete los gestores de contraseñas rellenan a ciegas. */
    public function test_password_fields_tell_password_managers_what_they_are(): void
    {
        $p = $this->pantallas();

        $this->assertStringContainsString('autocomplete="current-password"', $p['entrar']);
        $this->assertStringContainsString('autocomplete="username"', $p['entrar']);
        $this->assertStringContainsString('autocomplete="new-password"', $p['crear cuenta']);
        $this->assertStringContainsString('autocomplete="new-password"', $p['restablecer']);
        $this->assertStringContainsString('autocomplete="current-password"', $p['confirmar']);
    }

    /** El error va junto a su campo y enlazado a el, no en una lista arriba. */
    public function test_errors_sit_next_to_their_field(): void
    {
        $html = $this->from(route('login'))
            ->followingRedirects()
            ->post(route('login'), ['email' => 'nadie@ejemplo.com', 'password' => 'mal'])
            ->getContent();

        $this->assertMatchesRegularExpression('/id="email"[^>]*aria-invalid="true"[^>]*aria-describedby="email-error"/s', $html);
        $this->assertStringContainsString('id="email-error"', $html);
        $this->assertStringContainsString('data-error', $html);
    }

    /** El boton de ver la contraseña llega oculto: sin JS no haria nada. */
    public function test_the_show_password_button_starts_hidden(): void
    {
        preg_match_all('/<button[^>]*data-ver-contrasena[^>]*>/', $this->pantallas()['crear cuenta'], $m);

        $this->assertCount(2, $m[0]);
        foreach ($m[0] as $boton) {
            $this->assertStringContainsString(' hidden', $boton);
        }
    }

    public function test_every_form_sends_only_once(): void
    {
        foreach ($this->pantallas() as $nombre => $html) {
            preg_match_all('/<form method="POST"[^>]*>/', $html, $m);
            foreach ($m[0] as $form) {
                if (str_contains($form, 'logout')) {
                    continue;
                }
                $this->assertStringContainsString('data-envio', $form, "Un formulario de {$nombre} se puede enviar dos veces");
            }
        }
    }

    public function test_the_copy_is_spanish_and_uses_tu(): void
    {
        foreach ($this->pantallas() as $nombre => $html) {
            $texto = strip_tags($html);
            foreach (['workspace', 'Minimo', 'Email', 'Password', 'Log in', 'Remember', 'Forgot'] as $mal) {
                $this->assertStringNotContainsString($mal, $texto, "«{$mal}» en {$nombre}");
            }
        }
    }

    /**
     * El campo enfocado se selecciona como un bloque: los tiradores se
     * encienden con :focus-within, en CSS. No dependen del JS, asi que no
     * pueden quedarse esperandolo.
     */
    public function test_the_focused_field_is_selected_by_css_alone(): void
    {
        $css = file_get_contents(resource_path('css/app.css'));

        $this->assertMatchesRegularExpression('/\.acceso-campo:focus-within\s*>\s*i\s*\{\s*opacity:\s*1/', $css);
        $this->assertMatchesRegularExpression('/\.acceso-campo:focus-within\s*\{\s*outline-color/', $css);
    }
}
