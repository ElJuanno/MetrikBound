<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * El correo de desarrollo tiene que llegar a alguna parte.
 *
 * .env apuntaba a MAIL_HOST=mailpit, pero mailpit no estaba en el
 * docker-compose y, aunque lo hubiera estado, PHP corre en el host y no
 * resuelve el nombre de un contenedor. Recuperar la contrasena fallaba al
 * conectar, que es de las cosas que solo se descubren cuando alguien se queda
 * fuera de su cuenta.
 */
class CorreoDeDesarrolloTest extends TestCase
{
    use RefreshDatabase;

    public function test_asking_for_a_reset_sends_the_notification(): void
    {
        Notification::fake();

        $user = User::factory()->create(['email' => 'alguien@ejemplo.test']);

        $this->post(route('password.email'), ['email' => $user->email])
            ->assertSessionHasNoErrors();

        Notification::assertSentTo($user, ResetPassword::class);
    }

    /** El buzon esta declarado en el compose. */
    public function test_the_dev_mailbox_is_in_the_compose_file(): void
    {
        $compose = file_get_contents(__DIR__.'/../../docker-compose.yml');

        $this->assertStringContainsString('mailpit:', $compose, 'Falta el buzon de desarrollo');
        $this->assertStringContainsString("'1025:1025'", $compose, 'El SMTP tiene que publicarse en el host');
        $this->assertStringContainsString("'8025:8025'", $compose, 'La bandeja tiene que poder abrirse');
    }

    /**
     * Y se apunta a el por IP, no por el nombre del contenedor.
     *
     * Es el mismo motivo por el que DB_HOST es 127.0.0.1 y no 'mysql': lo que
     * conecta es artisan, desde el host, fuera de la red de Docker.
     */
    public function test_the_example_env_points_at_the_host_not_the_container(): void
    {
        $ejemplo = file_get_contents(__DIR__.'/../../.env.example');

        preg_match('/^MAIL_HOST=(.*)$/m', $ejemplo, $m);

        $this->assertNotEmpty($m, 'No hay MAIL_HOST en .env.example');
        $this->assertSame(
            '127.0.0.1',
            trim($m[1]),
            'Desde el host no se resuelve el nombre de un contenedor'
        );
    }
}
