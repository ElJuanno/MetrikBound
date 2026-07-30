<?php

namespace Tests\Feature;

use App\Models\Response;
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

    /** @var array<string, Survey> */
    private array $plantillas = [];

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
            'resultados-examen' => route('results.show', $encuestas['examen']),
            'perfil' => route('profile.edit'),
            'builder' => route('builder.edit', $encuestas['conRespuestas']),
            'builder-examen' => route('builder.edit', $encuestas['examen']),
            'builder-vacio' => route('builder.edit', $encuestas['vacia']),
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

        // Una carpeta por plantilla: el editor y lo que ve quien responde
        foreach ($this->plantillas as $titulo => $encuesta) {
            $slug = \Illuminate\Support\Str::slug($titulo);

            $editor = $this->actingAs($user)->get(route('builder.edit', $encuesta))->getContent();
            file_put_contents("$destino/plantilla-$slug-editor.html", $this->absolutizar($editor));

            auth()->logout();
            session()->flush();

            $publica = $this->get(route('surveys.public.show', $encuesta->share_token))->getContent();
            file_put_contents("$destino/plantilla-$slug-publica.html", $this->absolutizar($publica));
        }

        $this->escribirIndice($destino);

        $this->assertGreaterThanOrEqual(16, count(glob("$destino/*.html")));
    }

    /**
     * Portada del volcado: una hoja por plantilla, con lo que lleva cada una.
     *
     * Va aqui y no en un script suelto para que se regenere junto al resto:
     * un indice que hay que rehacer a mano queda desfasado en dos cambios.
     */
    private function escribirIndice(string $destino): void
    {
        $altoHoja = 1123;
        $filas = '';

        foreach (\App\Support\SurveyTemplates::catalog() as $plantilla) {
            $bloques = \App\Support\SurveyTemplates::blocks($plantilla);
            $slug = \Illuminate\Support\Str::slug($plantilla['title']);

            $finPorPagina = [];
            $preguntasPorPagina = [];

            foreach ($bloques as $b) {
                $pagina = $b['props']['page'] ?? 0;

                // Las franjas van pegadas al borde y falsearian la medida
                if (in_array($b['kind'], ['header_band', 'footer_band', 'badge'], true)) {
                    continue;
                }

                $finPorPagina[$pagina] = max(
                    $finPorPagina[$pagina] ?? 0,
                    ($b['y'] ?? 0) + \App\Support\SurveyTemplates::estimatedHeight($b)
                );

                if (str_starts_with($b['kind'], 'q_')) {
                    $preguntasPorPagina[$pagina] = ($preguntasPorPagina[$pagina] ?? 0) + 1;
                }
            }

            ksort($finPorPagina);

            $hojas = '';
            $llenados = [];

            foreach ($finPorPagina as $pagina => $fin) {
                $pct = (int) round($fin / $altoHoja * 100);
                $llenados[] = $pct;

                $hojas .= sprintf(
                    '<div class="hoja"><div class="relleno" style="height:%d%%"></div><span>%d%%<br><b>%d preg</b></span></div>',
                    $pct, $pct, $preguntasPorPagina[$pagina] ?? 0
                );
            }

            $diferencia = count($llenados) > 1 ? max($llenados) - min($llenados) : 0;

            $filas .= sprintf(
                '<article class="t"><h2>%s</h2><p class="meta">%d preguntas · %d %s · diferencia entre hojas: <b>%d puntos</b></p>'
                .'<div class="hojas">%s</div>'
                .'<div class="links"><a href="plantilla-%s-editor.html">Abrir en el editor</a>'
                .'<a href="plantilla-%s-publica.html">Ver como quien responde</a></div></article>',
                htmlspecialchars($plantilla['title']),
                count($plantilla['questions'] ?? []),
                count($finPorPagina),
                count($finPorPagina) === 1 ? 'hoja' : 'hojas',
                $diferencia, $hojas, $slug, $slug
            );
        }

        $estilo = 'body{margin:0;padding:40px;background:#f4f5f6;font:14px/1.5 Inter,system-ui,sans-serif;color:#14171a}'
            .'h1{font-size:26px;margin:0 0 6px;letter-spacing:-.02em}'
            .'.sub{color:#656d77;margin:0 0 28px;max-width:640px}'
            .'.t{background:#fff;border:1px solid #eceef0;border-radius:18px;padding:22px 24px;margin:0 0 16px;max-width:880px}'
            .'h2{font-size:16px;margin:0}.meta{margin:4px 0 0;color:#656d77;font-size:13px}'
            .'.hojas{display:flex;gap:10px;margin:18px 0;flex-wrap:wrap}'
            .'.hoja{position:relative;width:66px;height:93px;border:1px solid #cfd4d9;border-radius:6px;background:#fff;overflow:hidden;display:flex;align-items:flex-end}'
            .'.relleno{width:100%;background:#2f6feb;opacity:.16}'
            .'.hoja span{position:absolute;inset:0;display:grid;place-items:center;font-size:11px;color:#464d56;text-align:center;line-height:1.35}'
            .'.links{display:flex;gap:8px;flex-wrap:wrap}'
            .'.links a{padding:7px 13px;border:1px solid #cfd4d9;border-radius:9px;background:#fff;color:#14171a;text-decoration:none;font-size:13px;font-weight:600}'
            .'.links a:hover{background:#f4f5f6;border-color:#a2aab3}';

        file_put_contents("$destino/index.html",
            '<!doctype html><meta charset="utf-8"><title>Plantillas · reparto entre hojas</title>'
            ."<style>$estilo</style>"
            .'<h1>Plantillas · reparto entre hojas</h1>'
            .'<p class="sub">Cada rectángulo es una hoja A4 y lo azul es lo que lleva dentro. '
            .'Antes se llenaba de arriba abajo: la primera acababa al 89% y la última al 39%.</p>'
            .$filas
        );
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

        // Encuestas armadas con plantillas reales, para poder mirar la
        // paginacion y el reparto entre hojas sin crear datos a mano.
        $catalogo = array_values(\App\Support\SurveyTemplates::catalog());
        $desdePlantilla = null;
        $this->plantillas = [];

        foreach ($catalogo as $plantilla) {
            $encuesta = Survey::create($base + [
                'title' => $plantilla['title'],
                'description' => $plantilla['description'] ?? '',
                'status' => 'published',
            ]);

            $encuesta->update([
                'builder_state' => [
                    'v' => 2,
                    'page' => \App\Support\SurveyTemplates::defaultPage('#ffffff'),
                    'blocks' => \App\Support\SurveyTemplates::blocks($plantilla),
                ],
            ]);

            $this->plantillas[$plantilla['title']] = $encuesta;
            $desdePlantilla ??= $encuesta;
        }

        // Un examen: preguntas con puntos y clave de correccion
        $examen = Survey::create($base + [
            'title' => 'Examen de geografia',
            'description' => 'Dos preguntas puntuadas.',
            'status' => 'published',
        ]);
        $examen->update(['builder_state' => ['v' => 2, 'page' => null, 'blocks' => [
            ['id' => 'e1', 'kind' => 'q_radio', 'x' => 70, 'y' => 120, 'w' => 654, 'h' => 300,
                'props' => ['html' => '¿Capital de Francia?', 'options' => ['Madrid', 'París', 'Roma'],
                    'points' => 4, 'correct' => 'París', 'feedback' => 'Desde 987.', 'page' => 0]],
            ['id' => 'e2', 'kind' => 'q_check', 'x' => 70, 'y' => 460, 'w' => 654, 'h' => 260,
                'props' => ['html' => '¿Cuales son paises?', 'options' => ['París', 'España', 'Portugal'],
                    'points' => 6, 'correct' => ['España', 'Portugal'], 'page' => 0]],
        ]]]);

        // Entregas corregidas, para poder mirar el panel del examen: sin ellas
        // resultados del examen se veia igual que el de una encuesta normal y
        // la nota de corte no aparecia en ninguna pantalla del banco.
        foreach ([[10.0, 'ana'], [5.5, 'beto'], [4.0, 'caro']] as [$nota, $quien]) {
            Response::create([
                'survey_id' => $examen->id,
                'ip_hash' => hash('sha256', $quien),
                'score' => $nota,
                'max_score' => 10,
                'completed_at' => now()->subHours(3),
            ]);
        }

        $vacia = Survey::create($base + ['title' => 'Encuesta nueva', 'status' => 'draft']);
        $vacia->update(['builder_state' => ['v' => 2, 'page' => null, 'blocks' => []]]);

        return [
            'conRespuestas' => $conRespuestas,
            'vacia' => $vacia,
            'examen' => $examen,
            'plantilla' => $desdePlantilla,
            'borrador' => Survey::create($base + ['title' => 'Clima laboral 2026', 'status' => 'draft', 'description' => 'Todavia sin publicar.']),
            'cerrada' => Survey::create($base + ['title' => 'Evento de lanzamiento', 'status' => 'published', 'ends_at' => now()->subDays(2)]),
        ];
    }
}
