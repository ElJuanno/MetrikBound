<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Los mensajes del framework hablan el idioma del producto.
 *
 * No existia lang/, asi que todo caia al ingles: quien se equivocaba de
 * contraseña veia "These credentials do not match our records" en medio de
 * una pantalla en español, y los paginadores decian "Previous / Next".
 */
class MensajesEnEspanolTest extends TestCase
{
    use RefreshDatabase;

    /** El error de acceso, por la ruta real y no leyendo el archivo. */
    public function test_a_failed_login_speaks_spanish(): void
    {
        $user = User::factory()->create();

        $this->from(route('login'))
            ->post(route('login'), [
                'email' => $user->email,
                'password' => 'equivocada',
            ])
            ->assertSessionHasErrors([
                'email' => 'Estos datos no coinciden con ninguna cuenta.',
            ]);
    }

    /** Y el error de validacion nombra el campo como se lee en una frase. */
    public function test_validation_names_fields_in_spanish(): void
    {
        User::factory()->create(['email' => 'ocupado@ejemplo.test']);

        $this->from(route('register'))
            ->post(route('register'), [
                'name' => 'Alguien',
                'email' => 'ocupado@ejemplo.test',
                'password' => 'una-contraseña-larga',
                'password_confirmation' => 'una-contraseña-larga',
            ])
            ->assertSessionHasErrors([
                'email' => 'Ese correo ya está en uso.',
            ]);
    }

    public function test_the_paginator_speaks_spanish(): void
    {
        $this->assertSame('Siguiente &raquo;', trans('pagination.next'));
        $this->assertSame('&laquo; Anterior', trans('pagination.previous'));
    }

    /** El correo de recuperacion tambien: era el ultimo texto en ingles. */
    public function test_the_reset_email_subject_is_translated(): void
    {
        $this->assertSame(
            'Restablece tu contraseña',
            __('Reset Password Notification')
        );
    }

    /**
     * El mapa de attributes esta conectado: sin el, el mensaje diria
     * "El campo email es obligatorio" o directamente "email".
     */
    public function test_field_names_read_naturally(): void
    {
        $this->assertSame('correo', trans('validation.attributes.email'));
        $this->assertSame('contraseña', trans('validation.attributes.password'));
        $this->assertSame('fecha de cierre', trans('validation.attributes.ends_at'));
    }
}
