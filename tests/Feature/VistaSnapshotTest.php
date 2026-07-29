<?php

namespace Tests\Feature;

use App\Models\Survey;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Vuelca cada pantalla autenticada a HTML para poder mirarla.
 *
 * No es una prueba de regresion: es un banco para revisar el diseno sin
 * tener que iniciar sesion a mano. Se salta salvo que se pida el directorio
 * de salida por variable de entorno.
 *
 *   VISTAS_OUT=/ruta vendor/bin/phpunit --filter VistaSnapshotTest
 */
class VistaSnapshotTest extends TestCase
{
    use RefreshDatabase;

    public function test_dump_every_authenticated_screen(): void
    {
        $destino = getenv('VISTAS_OUT');

        if (! $destino) {
            $this->markTestSkipped('Sin VISTAS_OUT: este banco solo corre a pedido.');
        }

        @mkdir($destino, 0777, true);

        $user = User::factory()->create(['name' => 'Ana Torres', 'email' => 'ana@ejemplo.test']);
        $encuestas = $this->sembrarEncuestas($user);

        $pantallas = [
            'dashboard' => route('dashboard'),
            'encuestas' => route('surveys.index'),
            'encuestas-crear' => route('surveys.create'),
            'plantillas' => route('templates.index'),
            'resultados' => route('results.index'),
            'resultados-detalle' => route('results.show', $encuestas['conRespuestas']),
            'resultados-vacio' => route('results.show', $encuestas['borrador']),
            'perfil' => route('profile.edit'),
            'builder' => route('builder.edit', $encuestas['conRespuestas']),
            'builder-plantilla' => route('builder.edit', $encuestas['plantilla']),
            'encuesta-plantilla' => route('surveys.public.show', $encuestas['plantilla']->share_token),
        ];

        foreach ($pantallas as $nombre => $url) {
            $html = $this->actingAs($user)->get($url)->assertOk()->getContent();
            file_put_contents("$destino/$nombre.html", $this->absolutizar($html));
        }

        // Publicas: sin sesion. Sin esto la sesion de actingAs sobrevive y
        // /login devuelve una redireccion al panel en vez de la pantalla.
        auth()->logout();
        session()->flush();

        $publicas = [
            'welcome' => route('welcome'),
            'login' => route('login'),
            'registro' => route('register'),
            'encuesta-publica' => route('surveys.public.show', $encuestas['conRespuestas']->share_token),
            'encuesta-cerrada' => route('surveys.public.show', $encuestas['cerrada']->share_token),
        ];

        foreach ($publicas as $nombre => $url) {
            $html = $this->get($url)->getContent();
            file_put_contents("$destino/$nombre.html", $this->absolutizar($html));
        }

        $this->assertCount(16, glob("$destino/*.html"));
    }

    /** En pruebas APP_URL no lleva puerto; el volcado se sirve desde el
     *  servidor de desarrollo, que si lo lleva. */
    private function absolutizar(string $html): string
    {
        return str_replace('http://localhost/', 'http://localhost:8000/', $html);
    }

    private function sembrarEncuestas(User $user): array
    {
        $bloques = [
            // Posiciones con aire real: con los bloques a 140px uno de otro,
            // una pregunta de cuatro opciones (que necesita ~300) tapaba a la
            // siguiente y el banco mostraba un problema que no era del codigo.
            ['id' => 'b1', 'kind' => 'text', 'x' => 40, 'y' => 30, 'w' => 500, 'h' => 60, 'props' => ['html' => 'Encuesta de satisfaccion']],
            ['id' => 'b2', 'kind' => 'q_radio', 'x' => 40, 'y' => 120, 'w' => 500, 'h' => 300, 'props' => ['html' => '¿Como calificarias el servicio?', 'options' => ['Excelente', 'Bueno', 'Regular', 'Malo'], 'required' => true]],
            ['id' => 'b3', 'kind' => 'q_scale', 'x' => 40, 'y' => 450, 'w' => 500, 'h' => 110, 'props' => ['html' => 'Del 1 al 10, ¿nos recomendarias?', 'min' => 1, 'max' => 10]],
            ['id' => 'b4', 'kind' => 'q_text', 'x' => 40, 'y' => 590, 'w' => 500, 'h' => 120, 'props' => ['html' => '¿Que mejorarias?']],
        ];

        $base = [
            'user_id' => $user->id,
            'response_mode' => 'anonymous',
            'allow_multiple_responses' => true,
            'is_public' => true,
            'visibility' => 'public',
            'builder_state' => ['v' => 2, 'page' => null, 'blocks' => $bloques],
        ];

        $conRespuestas = Survey::create($base + [
            'title' => 'Satisfaccion de clientes Q3',
            'description' => 'Medimos como percibe el servicio quien ya compro al menos una vez.',
            'status' => 'published',
        ]);

        foreach ([['Excelente', 9, 'Todo bien, muy rapido'], ['Bueno', 8, 'Podrian mejorar el envio'], ['Excelente', 10, 'Sin quejas'], ['Regular', 5, 'Tardaron mucho'], ['Bueno', 7, '']] as $i => [$op, $esc, $txt]) {
            $r = $conRespuestas->responses()->create([
                'completed_at' => now()->subDays(5 - $i)->subHours($i),
                'ip_hash' => hash('sha256', "ip$i"),
            ]);
            $r->answers()->createMany([
                ['question_id' => null, 'block_id' => 'b2', 'block_index' => 1, 'value' => $op],
                ['question_id' => null, 'block_id' => 'b3', 'block_index' => 2, 'value' => (string) $esc],
                ['question_id' => null, 'block_id' => 'b4', 'block_index' => 3, 'value' => $txt],
            ]);
        }

        // Una encuesta armada con una plantilla real, para ver la paginacion
        $catalogo = \App\Support\SurveyTemplates::catalog();
        $plantilla = $catalogo[array_key_first($catalogo)];

        $desdePlantilla = Survey::create($base + [
            'title' => $plantilla['title'],
            'description' => $plantilla['description'] ?? '',
            'status' => 'published',
        ]);
        $desdePlantilla->update([
            'builder_state' => [
                'v' => 2,
                'page' => \App\Support\SurveyTemplates::defaultPage('#ffffff'),
                'blocks' => \App\Support\SurveyTemplates::blocks($plantilla),
            ],
        ]);

        return [
            'conRespuestas' => $conRespuestas,
            'plantilla' => $desdePlantilla,
            'borrador' => Survey::create($base + ['title' => 'Clima laboral 2026', 'status' => 'draft', 'description' => 'Todavia sin publicar.']),
            'cerrada' => Survey::create($base + ['title' => 'Evento de lanzamiento', 'status' => 'published', 'ends_at' => now()->subDays(2)]),
        ];
    }
}
