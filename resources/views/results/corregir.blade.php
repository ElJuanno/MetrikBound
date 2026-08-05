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
        <p class="card text-sm text-slate-700">{{ session('success') }}</p>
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
        @if(count($preguntas) > 1)
            <section class="card-flush p-4">
                <p class="label-eyebrow">Preguntas que se corrigen a mano</p>

                <div class="mt-3 flex flex-wrap gap-2">
                    @foreach($preguntas as $p)
                        @php($pendientes = $sinRevisarPorPregunta[$p['clave']] ?? 0)
                        <a href="{{ route('results.corregir', ['survey' => $survey, 'pregunta' => $p['clave']]) }}"
                           class="{{ $p['clave'] === $actual['clave'] ? 'btn-primary' : 'btn-secondary' }} max-w-full"
                           @if($p['clave'] === $actual['clave']) aria-current="true" @endif>
                            <span class="truncate">{{ Str::limit($p['enunciado'], 44) }}</span>
                            @if($pendientes > 0)
                                <span class="tabular-nums text-xs opacity-80">{{ $pendientes }}</span>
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

        <form method="POST" action="{{ route('results.corregir.guardar', $survey) }}">
            @csrf @method('PUT')

            {{-- El formulario vuelve al mismo sitio del que salió: corregir 250
                 respuestas es ir avanzando páginas, y volver siempre a la
                 primera obligaría a buscar dónde te habías quedado. --}}
            <input type="hidden" name="pregunta" value="{{ $actual['clave'] }}">
            <input type="hidden" name="page" value="{{ $respuestas->currentPage() }}">

            <section class="card-flush overflow-hidden">
                <div class="border-b border-slate-100 bg-slate-50/70 p-6">
                    <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="badge-gray">Vale {{ $paraLeer($actual['puntos']) }} puntos</span>

                                @if($actual['sinClave'])
                                    <span class="badge-warning">Sin respuesta correcta guardada</span>
                                @else
                                    <span class="badge-primary">Con respuesta correcta</span>
                                @endif
                            </div>

                            <h2 class="mt-3 text-xl font-semibold leading-7 text-slate-950">{{ $actual['enunciado'] }}</h2>

                            <p class="mt-2 text-sm text-slate-500">
                                @if($actual['sinClave'])
                                    Nadie las ha mirado todavía: la corrección del servidor no puntúa una pregunta sin
                                    respuesta correcta guardada, para no darla por fallada.
                                @else
                                    Ya llevan la nota que puso el servidor comparando con la respuesta correcta.
                                    Aquí se ajusta lo que esa comparación no puede ver.
                                @endif
                            </p>
                        </div>

                        <div class="shrink-0 text-left sm:text-right">
                            <p class="text-2xl font-semibold tabular-nums text-slate-950">{{ $respuestas->total() }}</p>
                            <p class="text-sm font-semibold text-slate-500">respuestas</p>
                        </div>
                    </div>
                </div>

                @if($respuestas->total() === 0)
                    <p class="p-6 text-sm text-slate-500">Todavía nadie respondió esta pregunta.</p>
                @else
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-sm">
                            <thead class="border-b border-slate-100 text-xs uppercase tracking-wide text-slate-500">
                                <tr>
                                    <th class="px-6 py-3">Quién</th>
                                    <th class="px-6 py-3">Respuesta</th>
                                    <th class="px-6 py-3">Estado</th>
                                    <th class="px-6 py-3 text-right">Puntos</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @foreach($respuestas as $r)
                                    <tr>
                                        <td class="px-6 py-4 align-top">
                                            <p class="font-semibold text-slate-950">{{ $r->persona }}</p>
                                            <p class="mt-1 text-xs text-slate-500">
                                                {{ $r->completed_at ? \Carbon\Carbon::parse($r->completed_at)->format('d/m/Y H:i') : '' }}
                                            </p>
                                        </td>

                                        <td class="px-6 py-4 align-top">
                                            <p class="max-w-xl whitespace-pre-line leading-6 text-slate-800">{{ $r->value ?: '(Sin respuesta)' }}</p>
                                        </td>

                                        <td class="px-6 py-4 align-top">
                                            @if($r->graded_at)
                                                <span class="badge-success">Revisada</span>
                                            @elseif($actual['sinClave'])
                                                <span class="badge-warning">Sin revisar</span>
                                            @else
                                                <span class="badge-gray">Corregida por el servidor</span>
                                            @endif
                                        </td>

                                        <td class="px-6 py-4 align-top text-right">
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
                                                   placeholder="—"
                                                   class="input w-24 text-center tabular-nums">

                                            @error('notas.'.$r->id)
                                                <p class="mt-1 text-xs text-accent-700">{{ $message }}</p>
                                            @enderror
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    <div class="flex flex-col gap-4 border-t border-slate-100 p-6 sm:flex-row sm:items-center sm:justify-between">
                        <p class="text-sm text-slate-500">
                            Se guardan todas las de esta página de una vez. Guarda antes de pasar a la siguiente.
                        </p>
                        <button type="submit" class="btn-primary shrink-0">Guardar notas de esta página</button>
                    </div>
                @endif
            </section>

            @if($respuestas->hasPages())
                <div class="mt-5">
                    {{ $respuestas->links() }}
                </div>
            @endif
        </form>
    @endif
</div>
@endsection
