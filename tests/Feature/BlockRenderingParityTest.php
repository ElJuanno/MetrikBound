<?php

namespace Tests\Feature;

use App\Models\Survey;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * El mismo tipo de bloque se implementa por separado en el editor (JS) y en la
 * encuesta publica (Blade). No hay forma de unificarlos sin reescribir uno de
 * los dos motores, pero si de detectar cuando se separan.
 *
 * Estos tests fallan si alguien agrega un bloque al catalogo del builder y se
 * olvida de la vista publica, que es exactamente como se rompe la
 * triplicacion: el bloque se ve lindo en el editor y no existe para quien
 * responde.
 */
class BlockRenderingParityTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Tipos declarados en resources/js/builder/config.js.
     *
     * @return array<int, string>
     */
    private function builderKinds(): array
    {
        $config = file_get_contents(resource_path('js/builder/config.js'));
        $body = substr($config, strpos($config, 'export const BLOCK_DEFAULTS'));

        preg_match_all('/^ {2,4}([a-z_0-9]+):\s*\{\s*?
?$/m', $body, $matches);

        // Se agrupan por 'kind' real: las variantes (divider_dashed, etc.)
        // comparten renderizador con su tipo base.
        $kinds = [];

        foreach ($matches[1] as $key) {
            preg_match('/'.preg_quote($key, '/').":\s*\{\s*kind:\s*'([a-z_0-9]+)'/", $body, $k);
            $kinds[] = $k[1] ?? $key;
        }

        return array_values(array_unique($kinds));
    }

    private function surveyWithEveryKind(User $owner): Survey
    {
        $blocks = [];
        $y = 0;

        foreach ($this->builderKinds() as $i => $kind) {
            $blocks[] = [
                'id' => 'b'.$i,
                'kind' => $kind,
                'variant' => null,
                'x' => 0,
                'y' => $y,
                'w' => 600,
                'h' => 80,
                'locked' => false,
                'z' => $i + 1,
                'props' => [
                    'html' => 'Bloque '.$kind,
                    'fontSize' => 14,
                    'color' => '#14171a',
                    'font' => 'system',
                    'align' => 'left',
                    'options' => ['Uno', 'Dos'],
                    'rows' => ['Fila'],
                    'required' => false,
                ],
            ];
            $y += 100;
        }

        return Survey::create([
            'user_id' => $owner->id,
            'title' => 'Todos los bloques',
            'status' => 'published',
            'response_mode' => 'anonymous',
            'allow_multiple_responses' => true,
            'is_public' => true,
            'visibility' => 'public',
            'builder_state' => ['v' => 2, 'page' => null, 'blocks' => $blocks],
        ]);
    }

    public function test_the_public_view_renders_every_block_kind_without_errors(): void
    {
        $survey = $this->surveyWithEveryKind(User::factory()->create());

        $this->get(route('surveys.public.show', $survey->share_token))
            ->assertOk()
            ->assertDontSee('Undefined', false)
            ->assertDontSee('htmlspecialchars', false);
    }

    public function test_every_question_kind_emits_an_input_in_the_public_view(): void
    {
        $survey = $this->surveyWithEveryKind(User::factory()->create());
        $blocks = $survey->builder_state['blocks'];

        $html = $this->get(route('surveys.public.show', $survey->share_token))
            ->assertOk()
            ->getContent();

        $sinInput = [];

        foreach ($blocks as $index => $block) {
            if (! str_starts_with($block['kind'], 'q_')) {
                continue;
            }

            // Cada pregunta tiene que producir al menos un control con su nombre
            if (! str_contains($html, 'answers['.$index.']')) {
                $sinInput[] = $block['kind'];
            }
        }

        $this->assertSame(
            [],
            $sinInput,
            'Estos tipos de pregunta existen en el builder pero no emiten ningun '
            .'control en la encuesta publica, asi que no se pueden responder: '
            .implode(', ', $sinInput)
        );
    }

    public function test_the_public_sheet_honours_the_page_settings(): void
    {
        $survey = $this->surveyWithEveryKind(User::factory()->create());

        $state = $survey->builder_state;
        $state['page'] = [
            'preset' => 'a3',
            'ori' => 'landscape',
            'bg' => ['type' => 'gradient', 'c1' => '#ffffff', 'c2' => '#eef4ff', 'dir' => '135deg'],
        ];
        $survey->builder_state = $state;
        $survey->save();

        // A3 horizontal = 420x297mm = 1587x1123px a 96dpi
        $this->get(route('surveys.public.show', $survey->share_token))
            ->assertOk()
            ->assertSee('--sheet-w:1587px', false)
            ->assertSee('--sheet-h:1123px', false)
            ->assertSee('linear-gradient(135deg, #ffffff, #eef4ff)', false);
    }

    public function test_blocks_carry_their_position_as_css_variables(): void
    {
        $survey = $this->surveyWithEveryKind(User::factory()->create());

        // La posicion va en variables y no en style inline: si vuelve a ser
        // inline, el modo movil no puede sobrescribirla y la encuesta obliga a
        // scroll horizontal en telefono.
        $this->get(route('surveys.public.show', $survey->share_token))
            ->assertOk()
            ->assertSee('class="s-block', false)
            ->assertSee('--x:', false)
            ->assertSee('--w:', false)
            ->assertDontSee('position:absolute;', false);
    }

    public function test_every_palette_entry_points_at_a_declared_block(): void
    {
        $catalog = file_get_contents(resource_path('js/builder/catalog.js'));
        preg_match_all("/\{ kind: '([a-z_0-9]+)'/", $catalog, $matches);

        $config = file_get_contents(resource_path('js/builder/config.js'));
        $body = substr($config, strpos($config, 'export const BLOCK_DEFAULTS'));

        $huerfanos = [];

        foreach (array_unique($matches[1]) as $kind) {
            // El patron llevaba un salto de linea literal, asi que exigia que
            // config.js estuviera guardado con CRLF: reescribir el archivo con
            // finales de linea Unix — o clonarlo en Linux — declaraba huerfanos
            // los 49 tipos de golpe. El fin de linea no tiene nada que ver con
            // lo que este test comprueba.
            if (! preg_match('/^ {2,4}'.preg_quote($kind, '/').':\s*\{\s*$/m', $body)) {
                $huerfanos[] = $kind;
            }
        }

        $this->assertSame(
            [],
            $huerfanos,
            'Entradas de la paleta sin defaults en config.js: '.implode(', ', $huerfanos)
        );
    }
}
