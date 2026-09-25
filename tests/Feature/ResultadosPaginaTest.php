<?php

namespace Tests\Feature;

use App\Models\Answer;
use App\Models\Response;
use App\Models\Survey;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * La pagina de resultados: un filtro para todo, titulos de verdad y un
 * estado vacio que dice por que.
 *
 * Tres fallos que esta pagina tuvo a la vez y que ningun test veia:
 *   - Las seis tarjetas de una encuesta de plantilla se titulaban «Pregunta».
 *     Las plantillas dejan html vacio y ponen el enunciado en el
 *     number_heading anterior; todos los fixtures de otros tests traian el
 *     texto en la propia pregunta, que es justo por lo que se escapo.
 *   - No habia filtros. Y el riesgo al ponerlos es que cada superficie
 *     filtre por su cuenta: cabecera 12, grafico 40, CSV con todo.
 *   - Un filtro que no deja nada no puede dar una pagina en blanco: se lee
 *     como "esta encuesta no tiene datos".
 */
class ResultadosPaginaTest extends TestCase
{
    use RefreshDatabase;

    private User $dueno;

    private Survey $survey;

    protected function setUp(): void
    {
        parent::setUp();

        // Las fechas de abajo son fijas: el eje de la serie se corta en hoy,
        // y con el reloj real el test cambiaria de un dia para otro.
        Carbon::setTestNow('2026-09-25 12:00:00');

        $this->dueno = User::factory()->create();

        // Como la dejan las plantillas: enunciado en el encabezado, pregunta
        // sin texto propio.
        $this->survey = Survey::create([
            'user_id' => $this->dueno->id,
            'title' => 'Satisfacción',
            'status' => 'published',
            'share_token' => (string) Str::uuid(),
            'builder_state' => ['v' => 2, 'page' => [], 'blocks' => [
                ['id' => 'h1', 'kind' => 'number_heading', 'props' => ['html' => '¿Te gustó el servicio?']],
                ['id' => 'q1', 'kind' => 'q_radio', 'props' => ['html' => '', 'options' => ['Sí', 'No']]],
                ['id' => 'h2', 'kind' => 'number_heading', 'props' => ['html' => '<b>¿Qué deberíamos mejorar?</b>']],
                ['id' => 'q2', 'kind' => 'q_text', 'props' => ['html' => '']],
                ['id' => 'q3', 'kind' => 'q_stars', 'props' => ['html' => '', 'stars' => 5]],
            ]],
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function entrega(string $cuando, string $gusto, string $mejora = 'Nada', int $estrellas = 4, array $extra = []): Response
    {
        $r = Response::create(array_merge([
            'survey_id' => $this->survey->id,
            'ip_hash' => hash('sha256', Str::random(8)),
            'completed_at' => Carbon::parse($cuando),
        ], $extra));

        Answer::create(['response_id' => $r->id, 'block_id' => 'q1', 'block_index' => 1, 'value' => $gusto]);
        Answer::create(['response_id' => $r->id, 'block_id' => 'q2', 'block_index' => 3, 'value' => $mejora]);
        Answer::create(['response_id' => $r->id, 'block_id' => 'q3', 'block_index' => 4, 'value' => (string) $estrellas]);

        return $r;
    }

    private function sembrar(): void
    {
        $this->entrega('2026-03-02 10:00', 'Sí', 'Los tiempos', 5);
        $this->entrega('2026-03-05 18:00', 'Sí', 'El precio', 4);
        $this->entrega('2026-06-15 09:00', 'No', 'Todo', 1);
    }

    private function ver(array $params = [])
    {
        return $this->actingAs($this->dueno)
            ->get(route('results.show', array_merge(['survey' => $this->survey], $params)))
            ->assertOk();
    }

    private function texto($respuesta): string
    {
        $html = preg_replace('#<script\b.*?</script>#si', '', $respuesta->getContent());

        return preg_replace('/\s+/u', ' ', strip_tags($html));
    }

    private function distribucion(array $stat): array
    {
        return array_column($stat['data'], 'count', 'label');
    }

    // ------------------------------------------------------------ titulos

    public function test_no_card_is_titled_pregunta(): void
    {
        $this->sembrar();

        $r = $this->ver();

        $titulos = array_column($r->viewData('stats'), 'question');

        $this->assertSame(
            ['¿Te gustó el servicio?', '¿Qué deberíamos mejorar?', 'Pregunta 3'],
            $titulos,
            'El titulo tiene que salir del encabezado numerado, no de html ?? label ?? "Pregunta"'
        );

        // Y en el HTML: ningun encabezado de tarjeta dice solo «Pregunta»
        $this->assertDoesNotMatchRegularExpression('#<h2[^>]*>\s*Pregunta\s*</h2>#u', $r->getContent());
        $this->assertStringContainsString('¿Te gustó el servicio?', $this->texto($r));
    }

    // ------------------------------------------------------------ un filtro para todo

    /**
     * Cabecera, agregacion por pregunta, serie, tabla y CSV cuentan lo mismo.
     */
    public function test_one_filter_reaches_header_aggregation_series_and_csv_link(): void
    {
        $this->sembrar();

        $marzo = ['periodo' => 'personalizado', 'desde' => '2026-03-01', 'hasta' => '2026-03-31'];

        $r = $this->ver($marzo);

        // Cabecera
        $this->assertSame(2, $r->viewData('responseCount'));
        $this->assertSame(3, $r->viewData('totalSinFiltro'));
        $this->assertStringContainsString('2 de 3 respuestas', $this->texto($r));

        // Agregacion: las dos de marzo dijeron que si
        $stats = $r->viewData('stats');
        $this->assertSame(2, $stats[0]['total_responses']);
        $this->assertSame(['Sí' => 2, 'No' => 0], $this->distribucion($stats[0]));

        // Media de estrellas solo de marzo: (5 + 4) / 2, no (5 + 4 + 1) / 3
        $this->assertEquals(4.5, $stats[2]['average']);

        // Texto abierto: la de junio no aparece
        $this->assertNotContains('Todo', array_column($stats[1]['data'], 'value'));

        // Serie: suma lo mismo que la cabecera
        $this->assertSame(2, array_sum(array_column($r->viewData('serie')['columnas'], 'n')));

        // Tabla de personas: la pagina tambien esta filtrada
        $this->assertSame(2, $r->viewData('responses')->total());

        // El enlace del CSV lleva el filtro
        $csv = $r->viewData('csvUrl');
        $this->assertStringContainsString('desde=2026-03-01', $csv);
        $this->assertStringContainsString('hasta=2026-03-31', $csv);
        $this->assertStringContainsString(e($csv), $r->getContent());
    }

    /**
     * El CSV descargado con el filtro trae solo esas filas.
     *
     * Depende de que ResponseCsvExporter::stream() acepte el filtro como
     * segundo argumento: ResultsController::export() ya se lo pasa.
     */
    public function test_the_csv_download_honours_the_filter(): void
    {
        $this->sembrar();

        $r = $this->actingAs($this->dueno)->get(route('results.export', [
            'survey' => $this->survey,
            'periodo' => 'personalizado',
            'desde' => '2026-03-01',
            'hasta' => '2026-03-31',
        ]))->assertOk();

        $filas = array_values(array_filter(explode("\n", trim($r->streamedContent()))));

        // Cabecera + las dos de marzo
        $this->assertCount(3, $filas, 'El CSV ignora el filtro de la pagina');
        $this->assertStringNotContainsString('Todo', implode("\n", $filas));
    }

    public function test_answering_a_value_filters_the_whole_page(): void
    {
        $this->sembrar();

        $r = $this->ver(['bloque' => 'q1', 'valor' => 'No']);

        $this->assertSame(1, $r->viewData('responseCount'));
        $this->assertSame(['Sí' => 0, 'No' => 1], $this->distribucion($r->viewData('stats')[0]));
        $this->assertStringContainsString('Respondieron «No»', $this->texto($r));
    }

    /** Cada barra de una opcion lleva al filtro cruzado de esa opcion. */
    public function test_choice_bars_link_to_the_cross_filter(): void
    {
        $this->sembrar();

        $fila = collect($this->ver()->viewData('stats')[0]['data'])->firstWhere('label', 'Sí');

        $this->assertNotNull($fila['href']);
        $this->assertStringContainsString('bloque=q1', $fila['href']);
        $this->assertStringContainsString('valor=S%C3%AD', $fila['href']);
    }

    // ------------------------------------------------------------ chips

    public function test_each_chip_removes_only_its_own_value(): void
    {
        $this->sembrar();

        $chips = $this->ver(['temporada' => ['primavera', 'verano']])->viewData('chips');

        $this->assertSame(['Primavera', 'Verano'], array_column($chips, 'texto'));

        // Quitar «Primavera» deja «Verano», y al reves
        $this->assertSame(['verano'], $chips[0]['sin']['temporada']);
        $this->assertSame(['primavera'], $chips[1]['sin']['temporada']);
    }

    // ------------------------------------------------------------ estado vacio

    public function test_a_filter_that_leaves_nothing_says_which_one_it_was(): void
    {
        $this->sembrar();

        // En invierno no hay nada: marzo es primavera, junio verano
        $r = $this->ver(['temporada' => ['invierno'], 'quien' => 'anonimos']);

        $this->assertSame(0, $r->viewData('responseCount'));

        $texto = $this->texto($r);
        $this->assertStringContainsString('Ninguna respuesta cumple estos filtros', $texto);
        $this->assertStringContainsString('Hay 3 respuestas en total', $texto);

        // Nombra al culpable y cuanto quedaria sin el
        $culpables = collect($r->viewData('culpables'))->keyBy('texto');
        $this->assertSame(3, $culpables['Invierno']['quedarian']);
        $this->assertSame(0, $culpables['Anónimas']['quedarian']);
        $this->assertStringContainsString('Sin este filtro quedarían 3', $texto);

        // Y ofrece quitarlo
        $this->assertStringContainsString('Quitar todos los filtros', $texto);
        $this->assertStringNotContainsString('temporada', parse_url($culpables['Invierno']['url'], PHP_URL_QUERY) ?? '');

        // No se dibujan tarjetas de preguntas vacias en su lugar
        $this->assertStringNotContainsString('id="pregunta-', $r->getContent());
    }

    public function test_a_survey_without_responses_is_not_the_filtered_empty_state(): void
    {
        $texto = $this->texto($this->ver(['temporada' => ['invierno']]));

        $this->assertStringContainsString('Aún no hay respuestas', $texto);
        $this->assertStringNotContainsString('Ninguna respuesta cumple estos filtros', $texto);
    }

    // ------------------------------------------------------------ serie

    /** Los dias sin respuestas cuentan: sin ellos, dos picos parecen seguidos. */
    public function test_the_time_series_keeps_the_empty_periods(): void
    {
        $this->entrega('2026-03-02 10:00', 'Sí');
        $this->entrega('2026-03-05 18:00', 'No');

        $serie = $this->ver(['agrupar' => 'dia'])->viewData('serie');

        $this->assertSame('dia', $serie['agrupacion']);
        $this->assertSame([1, 0, 0, 1], array_column($serie['columnas'], 'n'));
    }

    /** Sin elegir, seis meses no se dibujan en 200 columnas de un dia. */
    public function test_the_automatic_grouping_stays_readable(): void
    {
        $this->sembrar();

        $serie = $this->ver()->viewData('serie');

        $this->assertSame('semana', $serie['agrupacion']);
        $this->assertLessThanOrEqual(60, count($serie['columnas']));
        $this->assertSame(3, array_sum(array_column($serie['columnas'], 'n')));
    }

    /** Las semanas del PHP y las del SQL tienen que ser las mismas claves. */
    public function test_weekly_buckets_match_the_sql_grouping(): void
    {
        // Lunes y domingo de la misma semana ISO, y el lunes siguiente
        $this->entrega('2026-03-02 10:00', 'Sí');
        $this->entrega('2026-03-08 22:00', 'Sí');
        $this->entrega('2026-03-09 08:00', 'No');

        $serie = $this->ver(['agrupar' => 'semana'])->viewData('serie');

        $this->assertSame([2, 1], array_column($serie['columnas'], 'n'));
    }

    // ------------------------------------------------------------ memoria

    /**
     * Ninguna consulta de la pagina se trae todas las respuestas.
     *
     * Las que leen filas de responses van paginadas; las de answers van por
     * lotes. Lo demas son agregados (COUNT, AVG, MIN/MAX, GROUP BY).
     */
    public function test_the_page_never_loads_every_response(): void
    {
        $this->sembrar();

        DB::enableQueryLog();
        $this->ver(['temporada' => ['primavera']]);
        $consultas = array_column(DB::getQueryLog(), 'query');
        DB::disableQueryLog();

        foreach ($consultas as $sql) {
            $s = strtolower($sql);

            $leeFilas = preg_match('/^select\s+(\*|`responses`\.\*|`answers`\.`id`)/', $s)
                && (str_contains($s, 'from `responses`') || str_contains($s, 'from `answers`'));

            if ($leeFilas) {
                $this->assertMatchesRegularExpression('/\blimit\b/', $s, "Consulta sin limite: {$sql}");
            }
        }
    }

    // ------------------------------------------------------------ graficas

    /** Cada grafica tiene su equivalente legible, no solo divs con width. */
    public function test_charts_carry_a_readable_equivalent(): void
    {
        $this->sembrar();

        $html = $this->ver()->getContent();

        // Serie: cada periodo dicho en texto
        $this->assertStringContainsString('Semana del 2 mar 2026: 2 respuestas', $html);

        // Barras: la opcion y sus numeros como texto de la fila
        $this->assertMatchesRegularExpression('/2 · 66,7%/u', $html);

        // Histograma: la media marcada y dicha
        $this->assertStringContainsString('media 3,3', $html);
    }

    /** El texto abierto enseña tres y despliega el resto en la misma tarjeta. */
    public function test_open_answers_show_three_and_expand_in_place(): void
    {
        foreach (range(1, 5) as $i) {
            $this->entrega("2026-03-0{$i} 10:00", 'Sí', "Mejora número {$i}");
        }

        $html = $this->ver()->getContent();

        $this->assertStringContainsString('Ver las 5', $html);
        // Todas estan en la pagina (sin recargar), dentro del desplegable
        foreach (range(1, 5) as $i) {
            $this->assertStringContainsString("Mejora número {$i}", $html);
        }
        $this->assertMatchesRegularExpression('#<details[^>]*>\s*<summary[^>]*>\s*<span[^>]*>Ver las 5#u', $html);
    }

    /** Los ajustes van al final, plegados: los datos primero. */
    public function test_settings_come_after_the_data_and_start_folded(): void
    {
        $this->sembrar();

        $html = $this->ver()->getContent();

        $datos = strpos($html, 'data-pregunta');
        $ajustes = strpos($html, 'Ajustes de la encuesta');

        $this->assertNotFalse($datos);
        $this->assertNotFalse($ajustes);
        $this->assertLessThan($ajustes, $datos, 'Los ajustes vuelven a ir antes que los datos');
        $this->assertMatchesRegularExpression('#<details id="ajustes"(?![^>]*\bopen\b)[^>]*>#', $html);
    }
}
