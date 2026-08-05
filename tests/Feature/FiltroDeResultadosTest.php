<?php

namespace Tests\Feature;

use App\Models\Answer;
use App\Models\Response;
use App\Models\Survey;
use App\Models\User;
use App\Support\FiltroRespuestas;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Filtrar las respuestas de una encuesta.
 *
 * La pagina de resultados enseñaba siempre el total historico, que con dos
 * años de datos no responde a ninguna pregunta concreta. Estos tests fijan la
 * semantica: que entra, que no, y que un enlace manipulado a mano no rompa la
 * pagina.
 *
 * Se prueba contra la base de datos de verdad y no con dobles, porque la mitad
 * del filtro son expresiones SQL (MONTH, WEEKDAY, HOUR) cuyo comportamiento es
 * justo lo que hay que comprobar.
 */
class FiltroDeResultadosTest extends TestCase
{
    use RefreshDatabase;

    private Survey $survey;

    protected function setUp(): void
    {
        parent::setUp();

        $this->survey = Survey::create([
            'user_id' => User::factory()->create()->id,
            'title' => 'Encuesta con historia',
            'status' => 'published',
            'share_token' => (string) Str::uuid(),
            'builder_state' => [
                'v' => 2,
                'page' => [],
                'blocks' => [[
                    'id' => 'b1', 'kind' => 'q_radio', 'x' => 0, 'y' => 0, 'w' => 600, 'h' => null,
                    'props' => ['html' => '¿Te gustó?', 'options' => ['Sí', 'No']],
                ]],
            ],
        ]);
    }

    private function respuesta(string $cuando, array $extra = []): Response
    {
        return Response::create(array_merge([
            'survey_id' => $this->survey->id,
            'ip_hash' => hash('sha256', Str::random(8)),
            'completed_at' => Carbon::parse($cuando),
        ], $extra));
    }

    private function filtro(array $params): FiltroRespuestas
    {
        return FiltroRespuestas::desdePeticion(Request::create('/x', 'GET', $params));
    }

    /** @return array<int,int> ids que sobreviven al filtro */
    private function pasan(FiltroRespuestas $f): array
    {
        $q = Response::query()->where('responses.survey_id', $this->survey->id);
        $f->aplicar($q);
        $f->aplicarCorte($q, $this->survey->settings_json);

        return $q->orderBy('responses.id')->pluck('responses.id')->all();
    }

    public function test_without_any_filter_everything_passes(): void
    {
        $a = $this->respuesta('2026-01-15 10:00');
        $b = $this->respuesta('2025-06-02 22:00');

        $f = $this->filtro([]);

        $this->assertTrue($f->vacio());
        $this->assertSame([$a->id, $b->id], $this->pasan($f));
    }

    public function test_an_explicit_range_includes_the_whole_last_day(): void
    {
        $dentro = $this->respuesta('2026-03-12 18:40');
        $this->respuesta('2026-03-13 00:10');

        // Quien elige "hasta el 12" espera que cuente lo que llego el 12 por la
        // tarde: si el limite fuera medianoche del 12, ese caso se perderia.
        $f = $this->filtro(['desde' => '2026-03-10', 'hasta' => '2026-03-12']);

        $this->assertSame([$dentro->id], $this->pasan($f));
    }

    public function test_a_backwards_range_is_understood_instead_of_returning_nothing(): void
    {
        $dentro = $this->respuesta('2026-03-11 12:00');

        $f = $this->filtro(['desde' => '2026-03-12', 'hasta' => '2026-03-10']);

        $this->assertSame([$dentro->id], $this->pasan($f));
    }

    public function test_seasons_group_the_months_they_should(): void
    {
        $enero = $this->respuesta('2026-01-15 10:00');    // invierno
        $abril = $this->respuesta('2026-04-15 10:00');    // primavera
        $julio = $this->respuesta('2026-07-15 10:00');    // verano
        $octubre = $this->respuesta('2026-10-15 10:00');  // otono

        $this->assertSame([$enero->id], $this->pasan($this->filtro(['temporada' => ['invierno']])));
        $this->assertSame([$abril->id], $this->pasan($this->filtro(['temporada' => ['primavera']])));
        $this->assertSame([$julio->id], $this->pasan($this->filtro(['temporada' => ['verano']])));
        $this->assertSame([$octubre->id], $this->pasan($this->filtro(['temporada' => ['otono']])));

        // Varias a la vez suman, no se excluyen
        $this->assertSame(
            [$enero->id, $julio->id],
            $this->pasan($this->filtro(['temporada' => ['invierno', 'verano']]))
        );
    }

    /** Diciembre es invierno aunque caiga al final del año, no al principio. */
    public function test_december_counts_as_winter(): void
    {
        $diciembre = $this->respuesta('2025-12-20 10:00');
        $this->respuesta('2025-09-20 10:00');

        $this->assertSame([$diciembre->id], $this->pasan($this->filtro(['temporada' => ['invierno']])));
    }

    public function test_weekdays_use_monday_as_the_first_day(): void
    {
        // 2026-03-09 es lunes; 2026-03-15 es domingo
        $lunes = $this->respuesta('2026-03-09 10:00');
        $domingo = $this->respuesta('2026-03-15 10:00');

        $this->assertSame([$lunes->id], $this->pasan($this->filtro(['dia' => [1]])));
        $this->assertSame([$domingo->id], $this->pasan($this->filtro(['dia' => [7]])));
    }

    public function test_time_bands_split_the_day(): void
    {
        $madrugada = $this->respuesta('2026-03-10 03:00');
        $manana = $this->respuesta('2026-03-10 09:00');
        $tarde = $this->respuesta('2026-03-10 15:00');
        $noche = $this->respuesta('2026-03-10 22:00');

        $this->assertSame([$madrugada->id], $this->pasan($this->filtro(['franja' => ['madrugada']])));
        $this->assertSame([$manana->id], $this->pasan($this->filtro(['franja' => ['manana']])));
        $this->assertSame([$tarde->id], $this->pasan($this->filtro(['franja' => ['tarde']])));
        $this->assertSame([$noche->id], $this->pasan($this->filtro(['franja' => ['noche']])));
    }

    public function test_registered_and_anonymous_are_separable(): void
    {
        $conCuenta = $this->respuesta('2026-03-10 10:00', ['user_id' => User::factory()->create()->id]);
        $anonima = $this->respuesta('2026-03-10 11:00');

        $this->assertSame([$conCuenta->id], $this->pasan($this->filtro(['quien' => 'registrados'])));
        $this->assertSame([$anonima->id], $this->pasan($this->filtro(['quien' => 'anonimos'])));
    }

    public function test_passed_and_failed_use_the_author_pass_mark(): void
    {
        $alta = $this->respuesta('2026-03-10 10:00', ['score' => 8, 'max_score' => 10]);   // 80%
        $baja = $this->respuesta('2026-03-10 11:00', ['score' => 5, 'max_score' => 10]);   // 50%
        $sinCorregir = $this->respuesta('2026-03-10 12:00');

        // Corte por defecto: 60
        $this->assertSame([$alta->id], $this->pasan($this->filtro(['nota' => 'aprobados'])));
        $this->assertSame([$baja->id], $this->pasan($this->filtro(['nota' => 'suspensos'])));
        $this->assertSame([$sinCorregir->id], $this->pasan($this->filtro(['nota' => 'sin_corregir'])));

        // El autor baja el corte a 50 y el mismo 50% pasa a estar aprobado
        $this->survey->update(['settings_json' => ['quiz' => ['passMark' => 50]]]);

        $this->assertSame([$alta->id, $baja->id], $this->pasan($this->filtro(['nota' => 'aprobados'])));
    }

    public function test_a_grade_band_filters_by_percentage(): void
    {
        $this->respuesta('2026-03-10 10:00', ['score' => 9, 'max_score' => 10]);
        $media = $this->respuesta('2026-03-10 11:00', ['score' => 6, 'max_score' => 10]);
        $this->respuesta('2026-03-10 12:00', ['score' => 2, 'max_score' => 10]);

        $this->assertSame([$media->id], $this->pasan($this->filtro(['nota_min' => 50, 'nota_max' => 70])));
    }

    public function test_the_device_filter_counts_the_unknown_as_desktop(): void
    {
        $movil = $this->respuesta('2026-03-10 10:00', ['user_agent' => 'Mozilla/5.0 (iPhone) Mobile/15E148']);
        $escritorio = $this->respuesta('2026-03-10 11:00', ['user_agent' => 'Mozilla/5.0 (Windows NT 10.0)']);
        $sinDato = $this->respuesta('2026-03-10 12:00');

        $this->assertSame([$movil->id], $this->pasan($this->filtro(['dispositivo' => 'movil'])));

        // Sin user_agent no se puede afirmar que sea movil, y dejarlo fuera de
        // los dos lados haria que las partes no sumen el total.
        $this->assertSame([$escritorio->id, $sinDato->id], $this->pasan($this->filtro(['dispositivo' => 'escritorio'])));
    }

    /** El filtro que convierte la pagina en algo que responde preguntas. */
    public function test_filtering_by_what_someone_answered(): void
    {
        $dijoSi = $this->respuesta('2026-03-10 10:00');
        $dijoNo = $this->respuesta('2026-03-10 11:00');

        Answer::create(['response_id' => $dijoSi->id, 'block_id' => 'b1', 'block_index' => 0, 'value' => 'Sí']);
        Answer::create(['response_id' => $dijoNo->id, 'block_id' => 'b1', 'block_index' => 0, 'value' => 'No']);

        $this->assertSame(
            [$dijoSi->id],
            $this->pasan($this->filtro(['bloque' => 'b1', 'valor' => 'Sí']))
        );
    }

    public function test_filters_combine_instead_of_replacing_each_other(): void
    {
        $user = User::factory()->create();

        // Lunes por la mañana, con cuenta
        $elBueno = $this->respuesta('2026-03-09 09:00', ['user_id' => $user->id]);
        // Lunes por la mañana pero anonima
        $this->respuesta('2026-03-09 09:30');
        // Con cuenta pero domingo
        $this->respuesta('2026-03-15 09:00', ['user_id' => $user->id]);

        $f = $this->filtro(['dia' => [1], 'franja' => ['manana'], 'quien' => 'registrados']);

        $this->assertSame([$elBueno->id], $this->pasan($f));
    }

    /**
     * Un enlace copiado y editado a mano no puede dejar la pagina rota.
     */
    public function test_nonsense_in_the_url_is_ignored_not_fatal(): void
    {
        $a = $this->respuesta('2026-03-10 10:00');

        $f = $this->filtro([
            'periodo' => '../../etc/passwd',
            'desde' => 'ayer por la tarde',
            'hasta' => '9999-99-99',
            'temporada' => ['navidad'],
            'dia' => ['99', 'lunes'],
            'franja' => 'siesta',
            'quien' => 'DROP TABLE',
            'nota' => '1 OR 1=1',
            'nota_min' => -40,
            'nota_max' => 900,
            'dispositivo' => 'fax',
            'agrupar' => 'siglos',
        ]);

        $this->assertSame('todo', $f->periodo);
        $this->assertSame([], $f->temporadas);
        $this->assertSame([], $f->diasSemana);
        $this->assertSame([], $f->franjas);
        $this->assertNull($f->identificacion);
        $this->assertNull($f->nota);
        $this->assertNull($f->dispositivo);
        $this->assertSame('dia', $f->granularidad);

        // Fuera de rango se descarta: acotarlo dejaria un filtro de nota
        // activo, y eso esconderia las entregas sin corregir sin que nadie lo
        // haya pedido.
        $this->assertNull($f->notaMin);
        $this->assertNull($f->notaMax);

        $this->assertSame([$a->id], $this->pasan($f));
    }

    public function test_the_active_filters_can_be_read_back_as_words(): void
    {
        $f = $this->filtro([
            'periodo' => 'mes',
            'temporada' => ['verano'],
            'dia' => [6, 7],
            'quien' => 'anonimos',
        ]);

        $textos = array_column($f->activos(), 'texto');

        $this->assertContains('Este mes', $textos);
        $this->assertContains('Verano', $textos);
        $this->assertContains('Sábado', $textos);
        $this->assertContains('Domingo', $textos);
        $this->assertContains('Anónimas', $textos);
    }

    /** El filtro tiene que sobrevivir a la paginacion y a la descarga. */
    public function test_the_filter_survives_as_a_query_string(): void
    {
        $f = $this->filtro(['periodo' => 'mes', 'dia' => [1], 'quien' => 'registrados', 'agrupar' => 'semana']);

        $this->assertSame(
            ['periodo' => 'mes', 'dia' => [1], 'quien' => 'registrados', 'agrupar' => 'semana'],
            $f->comoQuery()
        );

        // Y el estado por defecto no ensucia la URL
        $this->assertSame([], $this->filtro([])->comoQuery());
    }

    public function test_the_grouping_changes_with_the_granularity(): void
    {
        $this->assertStringContainsString('DATE(', $this->filtro([])->agrupacion());
        $this->assertStringContainsString('%v', $this->filtro(['agrupar' => 'semana'])->agrupacion());
        $this->assertStringContainsString('%Y-%m', $this->filtro(['agrupar' => 'mes'])->agrupacion());
        $this->assertStringContainsString('QUARTER', $this->filtro(['agrupar' => 'trimestre'])->agrupacion());
        $this->assertStringContainsString('YEAR', $this->filtro(['agrupar' => 'ano'])->agrupacion());
    }
}
