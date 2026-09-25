<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Las clases de movimiento son un contrato: las vistas de resultados, el
 * panel y los listados las usan por nombre, y app.js las activa. Si una
 * desaparece de app.css la vista no falla, simplemente deja de moverse; y
 * si una oculta algo fuera de la regla de oro, el contenido queda en blanco
 * para quien no tiene JS o pidio menos movimiento. Ninguna de las dos cosas
 * se ve en una revision de codigo.
 */
class MovimientoTest extends TestCase
{
    private const CONTRATO = ['aparece', 'aparece-lista', 'crece-x', 'crece-y', 'cuenta', 'pegajoso'];

    // Las que se mueven. .cuenta la anima app.js y .pegajoso no entra.
    private const ANIMADAS = ['aparece', 'aparece-lista', 'crece-x', 'crece-y'];

    private function css(): string
    {
        $css = file_get_contents(__DIR__.'/../../resources/css/app.css');

        // Los comentarios nombran las clases y dirian que existen sin existir
        return preg_replace('#/\*.*?\*/#s', '', $css);
    }

    /**
     * Reglas de la hoja como [contexto, selector, declaraciones]. El contexto
     * es la cadena de @media/@layer que la envuelve; los @keyframes se
     * marcan para poder dejarlos fuera.
     *
     * @return array<int, array{0: string, 1: string, 2: string}>
     */
    private function reglas(string $css, string $contexto = ''): array
    {
        $reglas = [];
        $i = 0;
        $largo = strlen($css);

        while ($i < $largo) {
            $abre = strpos($css, '{', $i);
            if ($abre === false) {
                break;
            }

            // El cuerpo va hasta la llave que cierra esta, contando anidadas
            $nivel = 1;
            $j = $abre + 1;
            while ($j < $largo && $nivel > 0) {
                if ($css[$j] === '{') {
                    $nivel++;
                } elseif ($css[$j] === '}') {
                    $nivel--;
                }
                $j++;
            }

            // Lo que precede a la llave, despues del ultimo ; o } (un
            // @tailwind base; suelto no es parte del selector)
            $cabecera = trim(substr($css, $i, $abre - $i));
            $cabecera = trim(preg_replace('/^.*[;}]/s', '', $cabecera));
            $cuerpo = substr($css, $abre + 1, $j - $abre - 2);

            if (str_starts_with($cabecera, '@')) {
                $reglas = array_merge($reglas, $this->reglas($cuerpo, trim($contexto.' '.$cabecera)));
            } else {
                $reglas[] = [$contexto, $cabecera, $cuerpo];
            }

            $i = $j;
        }

        return $reglas;
    }

    private function nombra(string $selector, string $clase): bool
    {
        return (bool) preg_match('/\.'.preg_quote($clase, '/').'(?![\w-])/', $selector);
    }

    private function sinDeclaracion(string $cuerpo): string
    {
        return preg_replace('/\s+/', ' ', strtolower($cuerpo));
    }

    public function test_every_contract_class_is_declared(): void
    {
        $reglas = $this->reglas($this->css());

        foreach (self::CONTRATO as $clase) {
            $declarada = false;
            foreach ($reglas as [$contexto, $selector]) {
                if (! str_contains($contexto, '@keyframes') && $this->nombra($selector, $clase)) {
                    $declarada = true;
                    break;
                }
            }

            $this->assertTrue($declarada, "app.css no declara .{$clase}, y las vistas la usan por contrato");
        }
    }

    /**
     * Quien pidio menos movimiento no ve ninguno, aunque cambie la
     * preferencia con la pagina abierta: lo que estaba en marcha se para y
     * lo que esperaba oculto (.por-ver) aparece.
     */
    public function test_reduced_motion_neutralises_every_animated_class(): void
    {
        $reducidas = array_filter(
            $this->reglas($this->css()),
            fn ($r) => str_contains($r[0], 'prefers-reduced-motion: reduce')
        );
        $this->assertNotEmpty($reducidas, 'app.css no tiene bloque @media (prefers-reduced-motion: reduce)');

        foreach (self::ANIMADAS as $clase) {
            $parada = false;
            $destapada = false;

            foreach ($reducidas as [, $selector, $cuerpo]) {
                $decl = $this->sinDeclaracion($cuerpo);
                foreach (explode(',', $selector) as $uno) {
                    if (! $this->nombra($uno, $clase)) {
                        continue;
                    }
                    if (str_contains($decl, 'animation: none')) {
                        $parada = true;
                    }
                    if (str_contains($uno, '.por-ver')
                        && str_contains($decl, 'opacity: 1')
                        && str_contains($decl, 'transform: none')) {
                        $destapada = true;
                    }
                }
            }

            $this->assertTrue($parada, "Con movimiento reducido .{$clase} sigue animandose");
            $this->assertTrue($destapada, "Con movimiento reducido .{$clase}.por-ver sigue oculta");
        }
    }

    /**
     * La regla de oro. Una clase del contrato solo puede ocultar (opacity 0
     * o escala 0) bajo .con-movimiento y .por-ver, que pone app.js cuando
     * de verdad hay un observador vigilando. Una regla como
     * `.aparece { opacity: 0 }` dejaria la pagina en blanco sin JS.
     */
    public function test_nothing_is_hidden_unless_app_js_claimed_it(): void
    {
        foreach ($this->reglas($this->css()) as [$contexto, $selector, $cuerpo]) {
            if (str_contains($contexto, '@keyframes')) {
                continue;
            }

            $decl = $this->sinDeclaracion($cuerpo);
            $oculta = preg_match('/opacity:\s*0(?:\.0+)?\s*(;|$)/', $decl)
                || preg_match('/scale[xy]?\(\s*0\s*\)/', $decl)
                || str_contains($decl, 'visibility: hidden');
            if (! $oculta) {
                continue;
            }

            foreach (explode(',', $selector) as $uno) {
                foreach (self::CONTRATO as $clase) {
                    if (! $this->nombra($uno, $clase)) {
                        continue;
                    }
                    $this->assertStringContainsString('.con-movimiento', $uno, "«{$uno}» oculta sin que app.js haya marcado el documento");
                    $this->assertStringContainsString('.por-ver', $uno, "«{$uno}» oculta algo que ningun observador esta vigilando");
                }
            }
        }
    }

    /**
     * Con relleno 'both' o 'forwards' el ultimo fotograma gana para siempre
     * a cualquier regla normal. Asi .entra dejaba muertas las tarjetas
     * .alza de plantillas: el transform: none final tapaba el del hover.
     */
    public function test_entrance_animations_release_the_element_when_they_end(): void
    {
        foreach ($this->reglas($this->css()) as [$contexto, $selector, $cuerpo]) {
            if (str_contains($contexto, '@keyframes')) {
                continue;
            }

            $esEntrada = $this->nombra($selector, 'entra');
            foreach (self::ANIMADAS as $clase) {
                $esEntrada = $esEntrada || $this->nombra($selector, $clase);
            }
            if (! $esEntrada) {
                continue;
            }

            foreach (preg_split('/;/', $this->sinDeclaracion($cuerpo)) as $decl) {
                if (preg_match('/^\s*animation(-fill-mode)?:\s*(.+)$/', $decl, $m) && ! str_contains($m[2], 'none')) {
                    $this->assertDoesNotMatchRegularExpression('/\b(both|forwards)\b/', $m[2], "«{$selector}» retiene su ultimo fotograma");
                }
            }
        }
    }

    public function test_durations_come_from_short_tokens(): void
    {
        $css = $this->css();

        foreach (['--mov-corto', '--mov-medio', '--mov-largo'] as $token) {
            $this->assertMatchesRegularExpression('/'.$token.':\s*(\d+)ms;/', $css, "Falta el token {$token}");
            preg_match('/'.$token.':\s*(\d+)ms;/', $css, $m);
            $this->assertGreaterThanOrEqual(160, (int) $m[1], "{$token} es tan corto que no se percibe");
            $this->assertLessThanOrEqual(320, (int) $m[1], "{$token} hace esperar: el movimiento acompana, no se mira");
        }
        $this->assertMatchesRegularExpression('/--mov-escalon:\s*40ms;/', $css);

        // Las animaciones del contrato no repiten numeros sueltos
        foreach ($this->reglas($css) as [$contexto, $selector, $cuerpo]) {
            foreach (self::ANIMADAS as $clase) {
                if ($this->nombra($selector, $clase) && preg_match('/animation:\s*(?=\S)(?!none)([^;]+)/', $cuerpo, $m)) {
                    $this->assertStringContainsString('var(--mov-', $m[1], "«{$selector}» escribe su duracion a mano");
                }
            }
        }
    }

    /**
     * 40ms entre hijo e hijo, y del 12 en adelante todos juntos: una tabla
     * de 60 filas no puede tardar 2,4s en terminar de entrar.
     */
    public function test_the_list_stagger_stops_at_the_twelfth_child(): void
    {
        $css = $this->css();

        $this->assertMatchesRegularExpression('/\.aparece-lista\.visto\s*>\s*:nth-child\(n\+12\)/', $css);

        preg_match_all('/\.aparece-lista[^{]*:nth-child\((\d+)\)/', $css, $m);
        $this->assertNotEmpty($m[1]);
        $this->assertLessThanOrEqual(11, max(array_map('intval', $m[1])), 'El escalonado pasa del hijo 12');
    }
}
