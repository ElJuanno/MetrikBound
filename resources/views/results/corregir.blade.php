@extends('layouts.app')
@section('title', 'Corregir a mano')

@section('content')
@php
    // Los puntos se escriben con punto decimal (lo exige un input numérico) y
    // se leen con coma, que es como se escriben aquí.
    $paraEditar = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.');
    $paraLeer = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, ',', ''), '0'), ',');
@endphp

<div class="page-shell">
    <div>
        <a href="{{ route('results.show', $survey) }}" class="text-sm font-semibold text-slate-700 hover:text-slate-800">Volver a resultados</a>
        <h1 class="page-title">Corregir <span class="page-title-soft">a mano</span></h1>
        <p class="page-subtitle">
            {{ $survey->title }}. Una pregunta por pantalla, con todas sus respuestas:
            se corrige mejor comparando unas con otras que saltando de pregunta en pregunta.
        </p>
    </div>

    @if(session('success'))
        <p class="card aparece text-sm text-slate-700" role="status">{{ session('success') }}</p>
    @endif

    @if($preguntas === [] || $actual === null)
        <section class="rounded-lg border border-dashed border-slate-300 bg-white p-10 text-center">
            <h2 class="text-base font-semibold text-slate-950">No hay nada que corregir a mano</h2>
            <p class="mx-auto mt-2 max-w-md text-sm leading-6 text-slate-600">
                Esta pantalla es para las preguntas de texto con puntos: comparar letra a letra
                no sirve cuando «Nilo», «el Nilo» y «río Nilo» son la misma respuesta correcta.
                El resto de tipos los califica el servidor al recibir cada entrega.
            </p>
            <a href="{{ route('results.show', $survey) }}" class="btn-primary mt-5">Ver resultados</a>
        </section>
    @else
        @php
            $pendientesActual = $sinRevisarPorPregunta[$actual['clave']] ?? 0;

            // La página se parte en tres: lo que hay que mirar arriba, lo que
            // acertó y lo que llegó en blanco plegado debajo. El orden ya viene
            // así de la consulta; aquí solo se separa para dibujarlo.
            $filas = $respuestas->getCollection();
            $aRevisar = $filas->filter(fn ($r) => in_array($r->estado, ['pendiente', 'revisada'], true));
            $acertadas = $filas->where('estado', 'acertada');
            $enBlanco = $filas->where('estado', 'en_blanco');
        @endphp

        @if(count($preguntas) > 1)
            <section class="card-flush p-4">
                <p class="label-eyebrow">Preguntas que se corrigen a mano</p>

                <div class="mt-3 flex flex-wrap gap-2">
                    @foreach($preguntas as $p)
                        {{-- En bloque y no @php(...) en línea: Blade empareja un
                             @php( suelto con el siguiente @endphp de la vista. --}}
                        @php
                            $pendientes = $sinRevisarPorPregunta[$p['clave']] ?? 0;
                        @endphp
                        <a href="{{ route('results.corregir', ['survey' => $survey, 'pregunta' => $p['clave']]) }}"
                           class="{{ $p['clave'] === $actual['clave'] ? 'btn-primary' : 'btn-secondary' }} max-w-full"
                           @if($p['clave'] === $actual['clave']) aria-current="true" @endif>
                            <span class="truncate">{{ Str::limit($p['enunciado'], 44) }}</span>
                            @if($pendientes > 0)
                                <span class="font-mono text-xs tabular-nums opacity-80">{{ $pendientes }}</span>
                            @endif
                        </a>
                    @endforeach
                </div>
            </section>
        @endif

        @if($errors->any())
            <p class="border-l-2 border-accent-600 pl-3 text-sm text-accent-700">
                No se guardó nada: revisa las notas marcadas más abajo.
            </p>
        @endif

        <section class="card-flush aparece p-6">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="badge-gray">Vale <span class="font-mono">{{ $paraLeer($actual['puntos']) }}</span> puntos</span>

                        @if($actual['sinClave'])
                            <span class="badge-warning">Sin respuesta correcta guardada</span>
                        @else
                            <span class="badge-gray">Clave: <span class="font-mono">{{ $actual['respuesta'] }}</span></span>
                        @endif
                    </div>

                    <h2 class="mt-3 text-xl font-semibold leading-7 text-slate-950">{{ $actual['enunciado'] }}</h2>

                    <p class="mt-2 max-w-2xl text-sm leading-6 text-slate-600">
                        @if($actual['sinClave'])
                            Nadie las ha mirado todavía: la corrección del servidor no puntúa una pregunta sin
                            respuesta correcta guardada, para no darla por fallada.
                        @else
                            El servidor solo da por buena la respuesta idéntica a la clave. Las que no coinciden
                            salen primero: «el Nilo» puede estar tan bien como «Nilo», y eso lo decide una persona.
                        @endif
                    </p>
                </div>

                <div class="shrink-0 text-left sm:text-right">
                    <p class="font-mono text-3xl font-semibold tabular-nums text-slate-950">
                        <span id="contadorPendientes" class="cuenta" data-hasta="{{ $pendientesActual }}">{{ $pendientesActual }}</span>
                    </p>
                    <p class="text-sm font-semibold text-slate-600">por revisar</p>
                    <p class="mt-1 text-xs text-slate-500">
                        de <span class="font-mono tabular-nums">{{ $respuestas->total() }}</span> respuestas
                    </p>
                </div>
            </div>
        </section>

        @if($respuestas->total() === 0)
            <p class="card text-sm text-slate-500">Todavía nadie respondió esta pregunta.</p>
        @else
            <form id="formCorreccion" method="POST" action="{{ route('results.corregir.guardar', $survey) }}" class="space-y-5">
                @csrf @method('PUT')

                {{-- El formulario vuelve al mismo sitio del que salió: corregir 250
                     respuestas es ir avanzando páginas, y volver siempre a la
                     primera obligaría a buscar dónde te habías quedado. --}}
                <input type="hidden" name="pregunta" value="{{ $actual['clave'] }}">
                <input type="hidden" name="page" value="{{ $respuestas->currentPage() }}">

                {{-- Barra pegada arriba: con 50 filas, el botón de guardar y los
                     atajos siguen a la vista mientras bajas. Además es el PRIMER
                     botón de envío del formulario, y eso importa: pulsar Intro en
                     una nota usa el primero, y si fuera un «Dar por buena» le
                     pondría los puntos completos a la fila de arriba. --}}
                <div class="pegajoso -mx-4 flex flex-col gap-3 px-4 py-3 sm:-mx-6 sm:flex-row sm:items-center sm:justify-between sm:px-6">
                    <p class="hidden flex-wrap items-center gap-x-3 gap-y-1 text-xs text-slate-600 sm:flex" id="atajosCorreccion">
                        <span class="font-semibold text-slate-700">Atajos</span>
                        <span>elige una fila con clic o Tab, y</span>
                        <span><kbd class="rounded border border-slate-300 bg-white px-1.5 font-mono text-[11px] text-slate-700">↑</kbd> <kbd class="rounded border border-slate-300 bg-white px-1.5 font-mono text-[11px] text-slate-700">↓</kbd> moverte</span>
                        <span><kbd class="rounded border border-slate-300 bg-white px-1.5 font-mono text-[11px] text-slate-700">B</kbd> dar por buena</span>
                        <span><kbd class="rounded border border-slate-300 bg-white px-1.5 font-mono text-[11px] text-slate-700">0</kbd> poner cero</span>
                    </p>
                    <button type="submit" class="btn-primary shrink-0">Guardar notas escritas</button>
                </div>

                {{-- Lo que se guarda con un toque o un atajo se anuncia aquí:
                     sin esto, un lector de pantalla no sabría que la fila cambió. --}}
                <p id="avisoCorreccion" class="sr-only" role="status" aria-live="polite"></p>

                @php
                    // La de revisar se dibuja siempre, aunque esté vacía: decir
                    // «nada por revisar» es la respuesta que se vino a buscar.
                    $secciones = array_filter([
                        ['id' => 'revisar', 'titulo' => 'Para revisar', 'filas' => $aRevisar, 'plegada' => false],
                        ['id' => 'acertadas', 'titulo' => 'Coinciden con la clave', 'filas' => $acertadas, 'plegada' => true],
                    ], fn ($s) => ! $s['plegada'] || $s['filas']->isNotEmpty());
                @endphp

                @foreach($secciones as $sec)
                    @if($sec['plegada'])
                        {{-- Plegadas: ya tienen los puntos y no hay nada que decidir.
                             Siguen editables por si hay que bajar alguna. --}}
                        <details class="card-flush group overflow-hidden">
                            <summary class="flex cursor-pointer list-none items-center justify-between gap-3 px-6 py-4 text-sm [&::-webkit-details-marker]:hidden">
                                <span>
                                    <span class="font-semibold text-slate-950">{{ $sec['titulo'] }}</span>
                                    <span class="font-mono text-slate-500 tabular-nums">{{ $sec['filas']->count() }}</span>
                                </span>
                                <span class="text-xs font-semibold text-slate-600 group-open:hidden">Mostrar</span>
                                <span class="hidden text-xs font-semibold text-slate-600 group-open:inline">Ocultar</span>
                            </summary>
                    @else
                        <section class="card-flush overflow-hidden" aria-labelledby="titulo-{{ $sec['id'] }}">
                            <div class="border-b border-slate-100 px-6 py-4">
                                <h3 id="titulo-{{ $sec['id'] }}" class="text-sm font-semibold text-slate-950">
                                    {{ $sec['titulo'] }}
                                    <span class="font-mono font-normal text-slate-500 tabular-nums">{{ $sec['filas']->count() }}</span>
                                </h3>
                                <p class="mt-1 text-xs text-slate-500">
                                    Las que el servidor no dio por buenas y las que ya corregiste. Revisar una no la mueve de sitio.
                                </p>
                            </div>
                    @endif

                    @if($sec['filas']->isEmpty())
                        <p class="px-6 py-5 text-sm text-slate-600">
                            Nada por revisar en esta página: todas coinciden con la clave o llegaron en blanco.
                        </p>
                    @else
                        <div class="overflow-x-auto {{ $sec['plegada'] ? 'border-t border-slate-100' : '' }}">
                            <table class="w-full text-left text-sm">
                                <thead class="{{ $sec['plegada'] ? 'sr-only' : 'border-b border-slate-100 text-xs uppercase tracking-wide text-slate-500' }}">
                                    <tr>
                                        <th class="px-6 py-3">Quién</th>
                                        <th class="px-6 py-3">Respuesta</th>
                                        <th class="px-6 py-3">Estado</th>
                                        <th class="px-6 py-3 text-right">Puntos</th>
                                    </tr>
                                </thead>
                                <tbody class="{{ $sec['plegada'] ? '' : 'aparece-lista' }} divide-y divide-slate-100">
                                    @foreach($sec['filas'] as $r)
                                        @php
                                            $pendiente = $r->estado === 'pendiente';
                                            // Solo donde falta algo por dar: una acertada o una ya
                                            // revisada con todo no tienen nada que dar por bueno.
                                            $puedeDarPorBuena = in_array($r->estado, ['pendiente', 'revisada'], true)
                                                && (float) ($r->awarded_points ?? 0) < $actual['puntos'];
                                        @endphp
                                        <tr data-fila data-id="{{ $r->id }}" data-max="{{ $paraEditar($actual['puntos']) }}" data-persona="{{ $r->persona }}"
                                            tabindex="0"
                                            class="transition-colors duration-150 focus:bg-slate-50 [&:focus>td:first-child]:shadow-[inset_3px_0_0_theme(colors.accent.600)]">
                                            <td class="px-6 py-4 align-top">
                                                <p class="font-semibold text-slate-950">{{ $r->persona }}</p>
                                                <p class="mt-1 text-xs text-slate-500">
                                                    {{ $r->completed_at ? \Carbon\Carbon::parse($r->completed_at)->format('d/m/Y H:i') : '' }}
                                                </p>
                                                {{-- La nota de la entrega entera: dar por buena una
                                                     respuesta tiene que verse subir aquí mismo. --}}
                                                @if((float) $r->max_score > 0)
                                                    <p class="mt-1 font-mono text-xs tabular-nums text-slate-500" data-nota>Nota {{ $paraLeer($r->score) }} / {{ $paraLeer($r->max_score) }}</p>
                                                @endif
                                            </td>

                                            <td class="px-6 py-4 align-top">
                                                <p class="max-w-xl whitespace-pre-line leading-6 text-slate-800">{{ $r->value }}</p>
                                                @if($pendiente && ! $actual['sinClave'])
                                                    <p class="mt-2 border-l-2 border-accent-600 pl-2 text-xs leading-5 text-slate-700">
                                                        No coincide con la clave: <span class="font-mono text-slate-950">{{ $actual['respuesta'] }}</span>
                                                    </p>
                                                @endif
                                            </td>

                                            <td class="px-6 py-4 align-top" data-estado>
                                                @if($r->estado === 'revisada')
                                                    <span class="badge-success">Revisada</span>
                                                @elseif($r->estado === 'acertada')
                                                    <span class="badge-gray">Coincide con la clave</span>
                                                @elseif($actual['sinClave'])
                                                    <span class="badge-warning">Sin revisar</span>
                                                @else
                                                    <span class="badge-warning">Por revisar</span>
                                                @endif
                                            </td>

                                            <td class="px-6 py-4 align-top">
                                                <div class="flex items-start justify-end gap-2">
                                                    @if($puedeDarPorBuena)
                                                        {{-- Un toque, los puntos completos. Sin JS es un envío
                                                             del formulario; con JS guarda solo esta fila. --}}
                                                        <button type="submit" name="buena" value="{{ $r->id }}"
                                                                class="btn-secondary whitespace-nowrap px-3"
                                                                aria-label="Dar por buena la respuesta de {{ $r->persona }}">Dar por buena</button>
                                                    @endif

                                                    <label class="sr-only" for="nota-{{ $r->id }}">Puntos de {{ $r->persona }}</label>
                                                    <input id="nota-{{ $r->id }}"
                                                           type="number" name="notas[{{ $r->id }}]"
                                                           min="0" max="{{ $paraEditar($actual['puntos']) }}" step="0.5"
                                                           {{-- Vacio, no 0, mientras nadie la haya mirado. Con un 0
                                                                escrito de salida, guardar la pagina despues de leer
                                                                tres respuestas mandaba las cincuenta con nota, y las
                                                                cincuenta quedaban marcadas como revisadas: justo la
                                                                distincion que graded_at existe para crear. El
                                                                controlador ya deja en paz lo que llega vacio. --}}
                                                           value="{{ old('notas.'.$r->id, $r->graded_at ? $paraEditar($r->awarded_points ?? 0) : '') }}"
                                                           placeholder="{{ $r->estado === 'acertada' ? $paraEditar($r->awarded_points ?? $actual['puntos']) : '—' }}"
                                                           class="input w-20 text-center font-mono tabular-nums">
                                                </div>

                                                <p class="mt-1 text-right text-xs text-accent-700" data-error>@error('notas.'.$r->id){{ $message }}@enderror</p>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif

                    @if($sec['plegada'])
                        </details>
                    @else
                        </section>
                    @endif
                @endforeach

                @if($enBlanco->isNotEmpty())
                    {{-- En blanco no hay nada que leer ni que puntuar: valen 0 y
                         no llevan campo de nota, así que guardar no las toca. --}}
                    <details class="card-flush group overflow-hidden">
                        <summary class="flex cursor-pointer list-none items-center justify-between gap-3 px-6 py-4 text-sm [&::-webkit-details-marker]:hidden">
                            <span>
                                <span class="font-semibold text-slate-950">En blanco</span>
                                <span class="font-mono text-slate-500 tabular-nums">{{ $enBlanco->count() }}</span>
                            </span>
                            <span class="text-xs font-semibold text-slate-600 group-open:hidden">Mostrar</span>
                            <span class="hidden text-xs font-semibold text-slate-600 group-open:inline">Ocultar</span>
                        </summary>
                        <ul class="divide-y divide-slate-100 border-t border-slate-100">
                            @foreach($enBlanco as $r)
                                <li class="flex items-center justify-between gap-4 px-6 py-3 text-sm">
                                    <span class="font-semibold text-slate-950">{{ $r->persona }}</span>
                                    <span class="text-xs text-slate-500">
                                        {{ $r->completed_at ? \Carbon\Carbon::parse($r->completed_at)->format('d/m/Y H:i') : '' }}
                                    </span>
                                </li>
                            @endforeach
                        </ul>
                    </details>
                @endif

                <p class="text-sm text-slate-500">
                    «Dar por buena» y los atajos guardan al momento. Lo que escribas a mano en las casillas
                    se guarda con «Guardar notas escritas», todo junto; hazlo antes de pasar de página.
                </p>

                @if($respuestas->hasPages())
                    <div>
                        {{ $respuestas->links() }}
                    </div>
                @endif
            </form>

            <script>
                /*
                 * Corregir con un toque o una tecla.
                 *
                 * Sin JS todo funciona igual: «Dar por buena» es un botón de envío
                 * del formulario y la página vuelve con la fila revisada. Con JS se
                 * guarda esa fila sola, en segundo plano, y la fila cambia a
                 * «Revisada» en su sitio en vez de recargar la página entera.
                 *
                 * Las teclas solo actúan con una fila elegida, y nunca dentro de una
                 * casilla: ahí el 0 es un cero y las flechas suben y bajan la nota.
                 */
                (() => {
                    const form = document.getElementById('formCorreccion');
                    if (!form || !window.fetch || !window.FormData) return;

                    const aviso = document.getElementById('avisoCorreccion');
                    const contador = document.getElementById('contadorPendientes');
                    const token = form.querySelector('input[name="_token"]').value;
                    const pregunta = form.querySelector('input[name="pregunta"]').value;

                    const leer = (n) => String(Math.round(Number(n) * 100) / 100).replace('.', ',');
                    const editar = (n) => String(Math.round(Number(n) * 100) / 100);

                    // Solo las visibles: las de un grupo plegado no cuentan hasta que se abre.
                    // Se mira el <details> y no el tamaño: Chrome sigue dando cajas a
                    // lo que hay dentro de uno cerrado.
                    const filas = () => Array.from(form.querySelectorAll('tr[data-fila]'))
                        .filter((f) => !f.closest('details:not([open])'));

                    const avisar = (texto) => {
                        aviso.textContent = '';
                        window.setTimeout(() => { aviso.textContent = texto; }, 30);
                    };

                    const insignia = (clase, texto) => {
                        const span = document.createElement('span');
                        span.className = clase + ' aparece';
                        span.textContent = texto;
                        return span;
                    };

                    function marcar(fila, dato) {
                        const max = Number(fila.dataset.max);
                        const casilla = fila.querySelector('input[type="number"]');
                        if (casilla) casilla.value = editar(dato.puntos);

                        const estado = fila.querySelector('[data-estado]');
                        if (estado) estado.replaceChildren(insignia('badge-success', 'Revisada'));

                        const nota = fila.querySelector('[data-nota]');
                        if (nota) {
                            const nueva = document.createElement('span');
                            nueva.className = 'aparece';
                            nueva.textContent = 'Nota ' + leer(dato.nota) + ' / ' + leer(dato.maximo);
                            nota.replaceChildren(nueva);
                        }

                        const error = fila.querySelector('[data-error]');
                        if (error) error.textContent = '';

                        fila.dataset.revisada = '1';

                        // Con los puntos completos ya no hay nada que dar por bueno.
                        const boton = fila.querySelector('button[name="buena"]');
                        if (boton && Number(dato.puntos) >= max) {
                            if (document.activeElement === boton) fila.focus();
                            boton.hidden = true;
                        }
                    }

                    async function guardar(fila, puntos) {
                        if (fila.dataset.ocupada) return false;

                        const id = fila.dataset.id;
                        const datos = new FormData();
                        datos.append('_token', token);
                        datos.append('_method', 'PUT');
                        datos.append('pregunta', pregunta);
                        if (puntos === 'buena') datos.append('buena', id);
                        else datos.append('notas[' + id + ']', String(puntos));

                        fila.dataset.ocupada = '1';
                        fila.setAttribute('aria-busy', 'true');

                        try {
                            const r = await fetch(form.action, {
                                method: 'POST',
                                body: datos,
                                credentials: 'same-origin',
                                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                            });
                            const j = await r.json().catch(() => ({}));

                            if (!r.ok || !j.filas || !j.filas[id]) {
                                const primero = j.errors ? Object.values(j.errors)[0] : null;
                                const mensaje = (primero && primero[0])
                                    || 'No se pudo guardar. Recarga la página y vuelve a intentarlo.';
                                const error = fila.querySelector('[data-error]');
                                if (error) error.textContent = mensaje;
                                avisar(fila.dataset.persona + ': ' + mensaje);
                                return false;
                            }

                            const dato = j.filas[id];
                            marcar(fila, dato);

                            let texto = fila.dataset.persona + ': ' + leer(dato.puntos) + ' de ' + leer(fila.dataset.max)
                                + ' puntos. Nota ' + leer(dato.nota) + ' de ' + leer(dato.maximo) + '.';

                            if (j.pendientes !== null && j.pendientes !== undefined && contador) {
                                contador.textContent = j.pendientes;
                                contador.dataset.hasta = j.pendientes;
                                texto += Number(j.pendientes) === 0
                                    ? ' No queda ninguna por revisar.'
                                    : (Number(j.pendientes) === 1 ? ' Queda 1 por revisar.' : ' Quedan ' + j.pendientes + ' por revisar.');
                            }

                            avisar(texto);
                            return true;
                        } catch (e) {
                            avisar('No se pudo guardar: sin conexión con el servidor.');
                            return false;
                        } finally {
                            delete fila.dataset.ocupada;
                            fila.removeAttribute('aria-busy');
                        }
                    }

                    // Tras marcar con el teclado se pasa a la siguiente: corregir 16
                    // respuestas es bajar la lista, no ir buscando la próxima.
                    const siguiente = (fila) => {
                        const lista = filas();
                        const i = lista.indexOf(fila);
                        if (i >= 0 && lista[i + 1]) lista[i + 1].focus();
                    };

                    form.addEventListener('click', (e) => {
                        const boton = e.target.closest('button[name="buena"]');
                        if (boton) {
                            e.preventDefault();
                            guardar(boton.closest('tr[data-fila]'), 'buena');
                            return;
                        }

                        // Un clic en la fila (fuera de sus controles) la elige para los atajos.
                        const fila = e.target.closest('tr[data-fila]');
                        if (fila && !e.target.closest('input, button, a, label')) fila.focus();
                    });

                    document.addEventListener('keydown', async (e) => {
                        if (e.ctrlKey || e.metaKey || e.altKey) return;
                        if (!(e.target instanceof Element)) return;
                        if (e.target.closest('input, textarea, select, [contenteditable="true"]')) return;

                        const fila = e.target.closest('tr[data-fila]');
                        if (!fila || !form.contains(fila)) return;

                        const lista = filas();
                        const i = lista.indexOf(fila);

                        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                            e.preventDefault();
                            const destino = lista[e.key === 'ArrowDown' ? Math.min(lista.length - 1, i + 1) : Math.max(0, i - 1)];
                            if (destino) destino.focus();
                            return;
                        }

                        if (e.key === 'b' || e.key === 'B') {
                            e.preventDefault();
                            const boton = fila.querySelector('button[name="buena"]');
                            if (!boton || boton.hidden) {
                                avisar(fila.dataset.persona + ': ya tiene los puntos completos.');
                                return;
                            }
                            if (await guardar(fila, 'buena')) siguiente(fila);
                            return;
                        }

                        if (e.key === '0') {
                            e.preventDefault();
                            if (await guardar(fila, 0)) siguiente(fila);
                        }
                    });
                })();
            </script>
        @endif
    @endif
</div>
@endsection
