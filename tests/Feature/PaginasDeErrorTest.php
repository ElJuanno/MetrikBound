<?php

namespace Tests\Feature;

use App\Models\Survey;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Las paginas de error hablan español y ofrecen una salida.
 *
 * Se servian las del framework: fondo blanco, "Not Found" en ingles, sin
 * marca y sin ningun enlace. Quien recibia un enlace mal copiado se quedaba
 * con el boton de atras como unica opcion.
 */
class PaginasDeErrorTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_wrong_link_explains_itself_in_spanish(): void
    {
        $html = $this->get('/s/token-que-no-existe')
            ->assertNotFound()
            ->getContent();

        $this->assertStringContainsString('Esta página no existe', $html);
        $this->assertStringNotContainsString('Not Found', $html);
    }

    /** Y siempre deja por donde salir. */
    public function test_error_pages_offer_a_way_out(): void
    {
        $html = $this->get('/s/token-que-no-existe')->getContent();

        $this->assertStringContainsString(route('welcome'), $html, 'Sin enlace de salida');
        $this->assertStringContainsString('logo-metrikbound.svg', $html, 'Sin marca: parece otro sitio');
    }

    /**
     * Un 403 dice a quien pedirle acceso, en vez de dar un portazo.
     */
    public function test_a_forbidden_page_says_what_to_do(): void
    {
        $ajena = Survey::create([
            'user_id' => User::factory()->create()->id,
            'title' => 'De otra persona',
            'status' => 'draft',
            'response_mode' => 'anonymous',
            'allow_multiple_responses' => true,
            'is_public' => false,
            'visibility' => 'private',
            'builder_state' => ['v' => 2, 'page' => null, 'blocks' => []],
        ]);

        $html = $this->actingAs(User::factory()->create())
            ->get(route('results.show', $ajena))
            ->assertForbidden()
            ->getContent();

        $this->assertStringContainsString('No tienes acceso', $html);
        $this->assertStringContainsString('pide a quien la creó', $html);
    }

    /** El texto de cada codigo esta puesto, sin plantillas a medio hacer. */
    public function test_every_error_view_has_its_own_wording(): void
    {
        foreach (['403', '404', '419', '429', '500', '503'] as $codigo) {
            $vista = resource_path("views/errors/{$codigo}.blade.php");

            $this->assertFileExists($vista);

            $contenido = file_get_contents($vista);

            $this->assertStringContainsString("@section('titulo'", $contenido, "El $codigo no tiene titulo");
            $this->assertStringContainsString("@section('explicacion'", $contenido, "El $codigo no explica nada");
        }
    }
}
