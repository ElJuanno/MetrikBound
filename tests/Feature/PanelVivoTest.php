<?php

namespace Tests\Feature;

use App\Http\Controllers\DashboardController;
use App\Models\Response;
use App\Models\Survey;
use App\Models\SurveyCollaborator;
use App\Models\SurveyView;
use App\Models\User;
use App\Support\ActividadEncuestas;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * El panel y los dos listados dicen algo y dejan hacer algo.
 *
 * El panel tenia un sparkline de catorce puntos sin ejes ni numeros, las
 * encuestas se ordenaban por fecha de creacion (la que acababa de recibir
 * respuestas podia quedar al fondo), no habia busqueda ni filtro, y ninguna
 * pantalla sabia cuanta gente abrio cada enlace. Estos tests fijan lo que
 * se puede leer y usar ahora.
 */
class PanelVivoTest extends TestCase
{
    use RefreshDatabase;

    private function encuesta(User $dueno, string $titulo, array $extra = []): Survey
    {
        return Survey::create($extra + [
            'user_id' => $dueno->id,
            'title' => $titulo,
            'status' => 'published',
            'share_token' => (string) Str::uuid(),
            'builder_state' => ['v' => 2, 'page' => [], 'blocks' => []],
        ]);
    }

    private function respuestas(Survey $survey, int $cuantas, $cuando = null): void
    {
        for ($i = 0; $i < $cuantas; $i++) {
            Response::create([
                'survey_id' => $survey->id,
                'ip_hash' => hash('sha256', $survey->id.'-'.$i.'-'.microtime()),
                'completed_at' => $cuando ?? now()->subHour(),
            ]);
        }
    }

    private function aperturas(Survey $survey, int $cuantas): void
    {
        for ($i = 0; $i < $cuantas; $i++) {
            SurveyView::create([
                'survey_id' => $survey->id,
                'ip_hash' => hash('sha256', 'ap-'.$survey->id.'-'.$i),
                'viewed_at' => now()->subHours(2),
            ]);
        }
    }

    /** Fija la fecha del ultimo cambio del autor, que Eloquent pondria en "ahora". */
    private function editadaHace(Survey $survey, int $dias): void
    {
        DB::table('surveys')->where('id', $survey->id)->update([
            'created_at' => now()->subDays($dias),
            'updated_at' => now()->subDays($dias),
        ]);
    }

    /** @return array<int, \DOMElement> las filas del listado */
    private function filas(string $html): array
    {
        $dom = new \DOMDocument;
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8"?>'.$html);
        libxml_clear_errors();

        $filas = [];
        foreach ((new \DOMXPath($dom))->query('//ul[@data-lista]/li') as $li) {
            $filas[] = $li;
        }

        return $filas;
    }

    private function visibles(string $html): array
    {
        return array_values(array_map(
            fn ($li) => $li->getAttribute('data-titulo'),
            array_filter($this->filas($html), fn ($li) => ! $li->hasAttribute('hidden'))
        ));
    }

    // ------------------------------------------------------------------
    // Panel
    // ------------------------------------------------------------------

    /** Treinta columnas, una por dia, y su tabla para lector de pantalla. */
    public function test_the_chart_has_a_column_per_day_and_a_readable_equivalent(): void
    {
        $autor = User::factory()->create();
        $this->respuestas($this->encuesta($autor, 'Clima'), 2, now()->subDays(3));

        $html = $this->actingAs($autor)->get(route('dashboard'))->assertOk()->getContent();

        $this->assertSame(DashboardController::DIAS, substr_count($html, 'data-dia="'));
        $this->assertStringContainsString('<caption>Respuestas por día, últimos 30 días</caption>', $html);
        // La tabla dice el numero de cada dia, no solo que existe
        $this->assertMatchesRegularExpression('/<tr><th scope="row">[^<]+<\/th><td>2<\/td><\/tr>/u', $html);
    }

    /** La cifra grande es la del periodo, y se compara con el periodo anterior. */
    public function test_the_period_figure_counts_only_the_last_thirty_days(): void
    {
        $autor = User::factory()->create();
        $s = $this->encuesta($autor, 'Clima');
        $this->respuestas($s, 2, now()->subDays(5));
        $this->respuestas($s, 1, now()->subDays(40));

        $this->actingAs($autor)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('data-hasta="2"', false)
            // 2 contra 1: el doble
            ->assertSee('delta-up', false)
            ->assertSee('100%')
            ->assertSee('vs. los 30 días anteriores');
    }

    /** Sin nada en el periodo anterior no hay porcentaje que inventar. */
    public function test_there_is_no_variation_against_an_empty_period(): void
    {
        $this->assertNull(DashboardController::variacion(3, 0));
        $this->assertSame(200, DashboardController::variacion(3, 1));
        $this->assertSame(-50, DashboardController::variacion(1, 2));
    }

    /** Cada encuesta muestra su tasa: respuestas frente a aperturas. */
    public function test_each_survey_shows_its_response_rate(): void
    {
        $autor = User::factory()->create();
        $s = $this->encuesta($autor, 'Clima laboral');
        $this->aperturas($s, 4);
        $this->respuestas($s, 3);

        $this->actingAs($autor)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('75%')
            ->assertSee('3 de 4 aperturas')
            ->assertSee('crece-x', false);
    }

    /**
     * Respuestas sin aperturas es falta de dato: la cuenta de aperturas
     * empezo despues. Un "0%" ahi se lee como un numero roto.
     */
    public function test_a_rate_without_views_is_missing_data_not_zero(): void
    {
        $autor = User::factory()->create();
        $this->respuestas($this->encuesta($autor, 'Antigua'), 5);

        $this->actingAs($autor)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Aperturas sin registrar')
            // Ni en la celda de escritorio ni en la linea de movil
            ->assertDontSee('>0%<', false)
            ->assertDontSee('0% de quien abrió');
    }

    /** El enlace para compartir va limpio: sin modo de vista previa. */
    public function test_the_copy_link_is_the_clean_public_url(): void
    {
        $autor = User::factory()->create();
        $s = $this->encuesta($autor, 'Clima');

        $this->actingAs($autor)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('data-copiar="'.e($s->getPublicUrl()).'"', false);

        $this->assertStringNotContainsString('mode=', $s->getPublicUrl());
    }

    /** Sin encuestas, el panel explica el camino en vez de tres ceros. */
    public function test_an_empty_panel_explains_the_first_steps(): void
    {
        $this->actingAs(User::factory()->create())->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Primeros pasos')
            ->assertSee('Crear primera encuesta')
            ->assertDontSee('data-dia="', false);
    }

    /** Con encuestas pero sin respuestas, dice que hacer: compartir o publicar. */
    public function test_a_quiet_month_points_at_the_next_step(): void
    {
        $autor = User::factory()->create();
        $this->encuesta($autor, 'Borrador suelto', ['status' => 'draft']);

        $this->actingAs($autor)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Ninguna respuesta en los últimos 30 días.')
            ->assertSee('Terminar y publicar');
    }

    /**
     * Una serie con significado necesita 3:1 contra lo que tiene detras: la
     * tarjeta blanca y la banda que marca el dia bajo el raton.
     */
    public function test_the_series_colour_is_legible_against_its_backgrounds(): void
    {
        $componente = file_get_contents(resource_path('views/components/sparkline.blade.php'));
        preg_match('/class="([^"]*)"[^>]*data-serie/', $componente, $m);
        $this->assertNotEmpty($m, 'La barra de la serie no esta marcada con data-serie');
        $this->assertStringContainsString('bg-slate-700', $m[1]);

        $config = file_get_contents(base_path('tailwind.config.js'));
        preg_match('/const neutral = \{(.+?)\};/s', $config, $escala);
        preg_match_all("/(\d+):\s*'(#[0-9a-fA-F]{6})'/", $escala[1], $pares, PREG_SET_ORDER);
        $neutral = array_column($pares, 2, 1);

        foreach (['#ffffff', $neutral[100]] as $fondo) {
            $this->assertGreaterThanOrEqual(3.0, $this->contraste($neutral[700], $fondo), "La serie no llega a 3:1 sobre $fondo");
        }
    }

    // ------------------------------------------------------------------
    // Listados
    // ------------------------------------------------------------------

    /** Lo ultimo que paso va arriba: una respuesta nueva sube la encuesta. */
    public function test_the_listing_is_ordered_by_last_activity(): void
    {
        $autor = User::factory()->create();

        $vieja = $this->encuesta($autor, 'Vieja con respuesta nueva');
        $this->editadaHace($vieja, 30);
        $this->respuestas($vieja, 1, now()->subHour());

        $editada = $this->encuesta($autor, 'Editada anteayer');
        $this->editadaHace($editada, 2);

        $olvidada = $this->encuesta($autor, 'Olvidada');
        $this->editadaHace($olvidada, 90);

        $this->actingAs($autor)->get(route('surveys.index'))
            ->assertOk()
            ->assertSeeInOrder(['Vieja con respuesta nueva', 'Editada anteayer', 'Olvidada']);

        $this->actingAs($autor)->get(route('results.index'))
            ->assertOk()
            ->assertSeeInOrder(['Vieja con respuesta nueva', 'Editada anteayer', 'Olvidada']);
    }

    /**
     * Lista corta: viajan todas las filas y el filtro de la URL oculta las
     * que no coinciden, para que el navegador pueda volver a mostrarlas sin
     * pedir nada. La busqueda ignora tildes y mayusculas.
     */
    public function test_a_short_list_travels_whole_and_hides_what_does_not_match(): void
    {
        $autor = User::factory()->create();
        $this->encuesta($autor, 'Satisfacción del cliente');
        $this->encuesta($autor, 'Clima laboral', ['status' => 'draft']);

        $html = $this->actingAs($autor)->get(route('surveys.index', ['q' => 'SATISFACCION']))->assertOk()->getContent();

        $this->assertCount(2, $this->filas($html));
        $this->assertSame(['satisfaccion del cliente'], $this->visibles($html));
        $this->assertStringContainsString('data-filtro="navegador"', $html);

        $html = $this->actingAs($autor)->get(route('surveys.index', ['estado' => 'borrador']))->getContent();
        $this->assertSame(['clima laboral'], $this->visibles($html));
    }

    /** Lista larga: busca y pagina el servidor, con el mismo criterio. */
    public function test_a_long_list_is_searched_and_paginated_by_the_server(): void
    {
        $autor = User::factory()->create();

        for ($i = 1; $i <= ActividadEncuestas::LISTA_CORTA + 5; $i++) {
            $this->encuesta($autor, "Encuesta numero $i", ['status' => $i <= 3 ? 'draft' : 'published']);
        }
        $this->encuesta($autor, 'Evaluación única');

        $html = $this->actingAs($autor)->get(route('surveys.index'))->assertOk()->getContent();
        $this->assertStringContainsString('data-filtro="servidor"', $html);
        $this->assertCount(ActividadEncuestas::POR_PAGINA, $this->filas($html));
        $this->assertStringContainsString('page=2', $html);

        $html = $this->actingAs($autor)->get(route('surveys.index', ['q' => 'evaluacion']))->getContent();
        $this->assertSame(['evaluacion unica'], $this->visibles($html));

        $html = $this->actingAs($autor)->get(route('surveys.index', ['estado' => 'borrador']))->getContent();
        $filas = $this->filas($html);
        $this->assertCount(3, $filas);
        foreach ($filas as $li) {
            $this->assertSame('borrador', $li->getAttribute('data-estado'));
        }
    }

    /** Los estados de la lista larga (SQL) y la corta (PHP) cuentan igual. */
    public function test_state_counts_follow_the_status_badge_rules(): void
    {
        $autor = User::factory()->create();
        $this->encuesta($autor, 'Abierta');
        $this->encuesta($autor, 'Borrador', ['status' => 'draft']);
        $this->encuesta($autor, 'Vencida', ['ends_at' => now()->subDay()]);
        $this->encuesta($autor, 'Futura', ['starts_at' => now()->addDay()]);
        // Vencida le gana a programada, igual que en x-estado-encuesta
        $this->encuesta($autor, 'Vencida y futura', ['starts_at' => now()->addDay(), 'ends_at' => now()->subDay()]);
        $this->encuesta($autor, 'Parcial', ['settings_json' => ['quiz' => ['enabled' => true]]]);

        $conteos = ActividadEncuestas::conteosPorEstado(Survey::where('user_id', $autor->id));

        $this->assertSame(
            ['todas' => 6, 'borrador' => 1, 'publicada' => 2, 'programada' => 1, 'cerrada' => 2, 'examen' => 1],
            $conteos
        );

        $html = $this->actingAs($autor)->get(route('surveys.index'))->getContent();
        $porEstado = [];
        foreach ($this->filas($html) as $li) {
            $porEstado[$li->getAttribute('data-estado')] = ($porEstado[$li->getAttribute('data-estado')] ?? 0) + 1;
        }
        ksort($porEstado);

        $this->assertSame(['borrador' => 1, 'cerrada' => 2, 'programada' => 1, 'publicada' => 2], $porEstado);
    }

    /** Un filtro que no puede devolver nada no se ofrece. */
    public function test_the_exam_filter_appears_only_when_there_is_an_exam(): void
    {
        $autor = User::factory()->create();
        $this->encuesta($autor, 'Clima');

        $this->actingAs($autor)->get(route('surveys.index'))
            ->assertOk()
            ->assertDontSee('value="examen"', false);

        $this->encuesta($autor, 'Parcial', ['settings_json' => ['quiz' => ['enabled' => true]]]);

        $this->actingAs($autor)->get(route('surveys.index'))
            ->assertSee('value="examen"', false)
            ->assertSee('Exámenes');
    }

    /** Filtrar sin resultados dice que paso y como salir, no deja un hueco. */
    public function test_an_empty_filter_explains_itself(): void
    {
        $autor = User::factory()->create();
        $this->encuesta($autor, 'Clima');

        $this->actingAs($autor)->get(route('surveys.index', ['q' => 'no-existe']))
            ->assertOk()
            ->assertSee('Ninguna encuesta coincide con el filtro')
            ->assertSee('Quitar filtros');
    }

    public function test_empty_listings_explain_the_next_step(): void
    {
        $nuevo = User::factory()->create();

        $this->actingAs($nuevo)->get(route('surveys.index'))
            ->assertOk()
            ->assertSee('Todavía no tienes encuestas')
            ->assertSee('>Crear primera encuesta<', false);

        $this->actingAs($nuevo)->get(route('results.index'))
            ->assertOk()
            ->assertSee('Aún no hay nada que analizar')
            ->assertSee('>Crear encuesta<', false);
    }

    /** En resultados, lo compartido se distingue de lo propio. */
    public function test_results_marks_only_the_shared_surveys(): void
    {
        $dueno = User::factory()->create();
        $colaborador = User::factory()->create();
        $ajena = $this->encuesta($dueno, 'Ajena');
        $this->encuesta($colaborador, 'Propia');

        SurveyCollaborator::create([
            'survey_id' => $ajena->id,
            'user_id' => $colaborador->id,
            'role' => 'viewer',
            'created_at' => now(),
        ]);

        $this->actingAs($colaborador)->get(route('results.index'))
            ->assertOk()
            ->assertSee('Ajena')
            ->assertSee('Propia')
            ->assertSee('>Compartida<', false);

        $this->actingAs($dueno)->get(route('results.index'))
            ->assertOk()
            ->assertDontSee('>Compartida<', false);
    }

    /** Con respuestas se ofrece el CSV; sin ellas, el enlace para conseguirlas. */
    public function test_results_rows_offer_the_useful_action(): void
    {
        $autor = User::factory()->create();
        $con = $this->encuesta($autor, 'Con respuestas');
        $this->respuestas($con, 2);
        $sin = $this->encuesta($autor, 'Sin respuestas');

        $this->actingAs($autor)->get(route('results.index'))
            ->assertOk()
            ->assertSee(route('results.export', $con), false)
            ->assertDontSee(route('results.export', $sin), false)
            ->assertSee('data-copiar="'.e($sin->getPublicUrl()).'"', false);
    }

    /** Luminancia y contraste WCAG 2.1, la misma aritmetica que DesignSystemTest. */
    private function contraste(string $a, string $b): float
    {
        $l = function (string $hex): float {
            $c = array_map(function ($x) {
                $v = hexdec($x) / 255;

                return $v <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
            }, str_split(ltrim($hex, '#'), 2));

            return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
        };

        [$la, $lb] = [$l($a), $l($b)];

        return (max($la, $lb) + 0.05) / (min($la, $lb) + 0.05);
    }
}
