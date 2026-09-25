@props(['listado', 'accion', 'id' => 'buscarEncuesta'])

{{--
    Busqueda por titulo y filtro por estado de un listado de encuestas.

    Con la lista corta (ActividadEncuestas::LISTA_CORTA) todas las filas ya
    estan en la pagina y filtra el navegador, sin recargar. Con la larga el
    mismo formulario va al servidor, que busca y pagina. Sin JS el formulario
    funciona igual en los dos casos: por eso es un GET de verdad y no un
    buscador pintado.

    La pagina marca su lista con [data-lista] (filas con data-titulo,
    data-estado y data-examen) y su aviso vacio con [data-sin-coincidencias].
--}}

@php($conteos = $listado['conteos'])

<form method="GET" action="{{ $accion }}" role="search"
      {{ $attributes->merge(['class' => 'pegajoso z-20 flex flex-col gap-3 border-b border-slate-100 bg-white px-5 py-3 md:flex-row md:items-center']) }}
      data-filtro="{{ $listado['enNavegador'] ? 'navegador' : 'servidor' }}">
    <div class="md:w-72">
        <label for="{{ $id }}" class="sr-only">Buscar por título</label>
        <input id="{{ $id }}" name="q" type="search" value="{{ $listado['q'] }}" autocomplete="off"
               placeholder="Buscar por título" class="input">
    </div>

    <fieldset class="flex flex-wrap gap-1.5">
        <legend class="sr-only">Filtrar por estado</legend>
        @foreach(['' => 'Todas'] + \App\Support\ActividadEncuestas::ESTADOS as $clave => $texto)
            @php($cuantas = $clave === '' ? $conteos['todas'] : $conteos[$clave])
            {{-- Un filtro que no puede devolver nada es ruido. --}}
            @continue($clave !== '' && $cuantas === 0 && $listado['estado'] !== $clave)
            <label class="cursor-pointer">
                <input type="radio" name="estado" value="{{ $clave }}" class="peer sr-only" @checked(($listado['estado'] ?? '') === $clave)>
                <span class="inline-flex items-center gap-1.5 rounded-full border border-slate-300 px-3 py-1 text-xs font-medium text-slate-700 transition-colors hover:bg-slate-50 peer-checked:border-slate-900 peer-checked:bg-slate-900 peer-checked:text-white peer-focus-visible:outline peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-accent-600">
                    {{ $texto }} <span class="font-mono">{{ $cuantas }}</span>
                </span>
            </label>
        @endforeach
    </fieldset>

    <p class="text-xs text-slate-500 md:ml-auto" aria-live="polite" data-contador>
        @if($listado['visibles'] !== $listado['total'])
            {{ $listado['visibles'] }} de {{ $listado['total'] }}
        @endif
    </p>
    {{-- Solo hace falta cuando busca el servidor; en la lista corta cada tecla
         ya filtra. [&[hidden]]:hidden porque .btn-secondary pone display y le
         ganaria al [hidden] del preflight. --}}
    <button type="submit" class="btn-secondary [&[hidden]]:hidden" @if($listado['enNavegador']) hidden @endif>Buscar</button>
</form>

@once
<script>
// Al terminar de cargar: la lista va despues del formulario en el documento.
document.addEventListener('DOMContentLoaded', function () {
    const form = document.querySelector('form[data-filtro]');
    const lista = document.querySelector('[data-lista]');
    if (!form) return;

    if (form.dataset.filtro !== 'navegador' || !lista) {
        // Lista larga: elegir un estado ya es una decision, no hace falta
        // pulsar Buscar ademas.
        form.addEventListener('change', (e) => { if (e.target.name === 'estado') form.submit(); });
        return;
    }

    // Mismo criterio que ActividadEncuestas::normalizar(): sin tildes y en
    // minusculas, para que "satisfaccion" encuentre "Satisfacción".
    const normalizar = (t) => t.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().trim();

    const filas = Array.from(lista.children);
    const vacio = document.querySelector('[data-sin-coincidencias]');
    const contador = form.querySelector('[data-contador]');
    const buscar = form.querySelector('input[name=q]');

    const aplicar = () => {
        const q = normalizar(buscar.value);
        const estado = (form.querySelector('input[name=estado]:checked') || {}).value || '';
        let visibles = 0;

        filas.forEach((fila) => {
            const porTexto = !q || fila.dataset.titulo.includes(q);
            const porEstado = !estado
                || (estado === 'examen' ? fila.dataset.examen === '1' : fila.dataset.estado === estado);
            fila.hidden = !(porTexto && porEstado);
            if (!fila.hidden) visibles++;
        });

        if (vacio) vacio.hidden = visibles > 0;
        contador.textContent = visibles === filas.length ? '' : `${visibles} de ${filas.length}`;

        // La URL guarda el filtro: recargar o volver atras lo conserva.
        const url = new URL(window.location.href);
        q ? url.searchParams.set('q', buscar.value.trim()) : url.searchParams.delete('q');
        estado ? url.searchParams.set('estado', estado) : url.searchParams.delete('estado');
        history.replaceState(null, '', url);
    };

    buscar.addEventListener('input', aplicar);
    form.addEventListener('change', aplicar);
    form.addEventListener('submit', (e) => { e.preventDefault(); aplicar(); });

    document.querySelectorAll('[data-quitar-filtros]').forEach((enlace) => enlace.addEventListener('click', (e) => {
        e.preventDefault();
        buscar.value = '';
        form.querySelector('input[name=estado][value=""]').checked = true;
        aplicar();
        buscar.focus();
    }));
});
</script>
@endonce
