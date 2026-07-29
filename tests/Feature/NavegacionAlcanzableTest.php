<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Toda seccion tiene que poder alcanzarse desde cualquier ancho.
 *
 * La barra lateral solo existe en escritorio. Al bajar "Cuenta" a su pie,
 * en telefono dejo de haber forma de llegar al perfil: el menu de pastillas
 * de movil recorre otra lista. Un enlace que existe en una sola de las dos
 * navegaciones desaparece a la mitad de los tamanos sin avisar.
 */
class NavegacionAlcanzableTest extends TestCase
{
    use RefreshDatabase;

    /** Rutas que el menu tiene que ofrecer siempre. */
    private const SECCIONES = [
        'dashboard',
        'surveys.index',
        'templates.index',
        'results.index',
        'profile.edit',
    ];

    public function test_every_section_is_linked_from_the_page(): void
    {
        $html = $this->actingAs(User::factory()->create())
            ->get(route('dashboard'))
            ->assertOk()
            ->getContent();

        foreach (self::SECCIONES as $ruta) {
            $this->assertStringContainsString(
                route($ruta),
                $html,
                "No hay ningun enlace a $ruta"
            );
        }
    }

    /**
     * Y cada una tiene que aparecer en las dos navegaciones: la lateral de
     * escritorio y el menu de pastillas de movil.
     */
    public function test_every_section_appears_in_both_navigations(): void
    {
        $html = $this->actingAs(User::factory()->create())
            ->get(route('dashboard'))
            ->assertOk()
            ->getContent();

        // El menu de movil es el <nav> que lleva lg:hidden
        preg_match('/<nav[^>]*lg:hidden[^>]*>(.*?)<\/nav>/s', $html, $movil);
        $this->assertNotEmpty($movil, 'No se encontro el menu de movil');

        // El de escritorio vive dentro del <aside>
        preg_match('/<aside.*?<\/aside>/s', $html, $escritorio);
        $this->assertNotEmpty($escritorio, 'No se encontro la barra lateral');

        foreach (self::SECCIONES as $ruta) {
            $this->assertStringContainsString(
                route($ruta),
                $movil[1],
                "$ruta no se puede alcanzar en movil"
            );

            $this->assertStringContainsString(
                route($ruta),
                $escritorio[0],
                "$ruta no se puede alcanzar en escritorio"
            );
        }
    }

    /** Cerrar sesion tampoco puede quedarse en un solo tamano. */
    public function test_logging_out_is_reachable_on_both(): void
    {
        $html = $this->actingAs(User::factory()->create())
            ->get(route('dashboard'))
            ->assertOk()
            ->getContent();

        $this->assertSame(
            2,
            substr_count($html, route('logout')),
            'Cerrar sesion tiene que estar en la barra lateral y en la cabecera de movil'
        );
    }
}
