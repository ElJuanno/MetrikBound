@props(['respuesta', 'stat', 'survey', 'esDueno' => false])

{{--
    Una respuesta de texto libre o un adjunto, en una fila.

    Antes cada respuesta era una tarjeta gris con su fecha en un renglon
    aparte: 110px por respuesta, y la tarjeta de texto abierto medía 1344px
    con diez respuestas. En fila, con la fecha a la derecha, son unos 40.
--}}
@php
    $archivo = $stat['kind'] === 'q_file' ? \App\Support\AnswerFiles::decode($respuesta['value']) : null;
    $corrige = $esDueno && ($stat['correccion_manual'] ?? false);
@endphp

<li class="py-2.5">
    <div class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
        <div class="min-w-0 flex-1">
            @if($archivo)
                <a href="{{ route('results.file', [$survey, $respuesta['answer_id']]) }}"
                   class="text-sm font-medium text-accent-700 hover:underline">{{ $archivo['name'] }}</a>
                <span class="ml-2 text-xs text-slate-500">{{ \App\Support\AnswerFiles::humanSize($archivo['size'] ?? 0) }}</span>
            @else
                <p class="break-words text-sm leading-6 text-slate-800">{{ $respuesta['value'] ?: '(Sin respuesta)' }}</p>
            @endif
        </div>

        @if(isset($respuesta['date']))
            <time class="shrink-0 font-mono text-[11px] tabular-nums text-slate-500"
                  datetime="{{ \Carbon\Carbon::parse($respuesta['date'])->toIso8601String() }}">{{ \Carbon\Carbon::parse($respuesta['date'])->format('d/m/Y H:i') }}</time>
        @endif
    </div>

    {{-- Correccion a mano. La automatica compara el texto tal cual, y nadie
         escribe "Nilo", "el Nilo" y "rio Nilo" igual siendo las tres
         correctas. --}}
    @if($corrige)
        <form method="POST"
              action="{{ route('results.grade', [$survey, $respuesta['answer_id']]) }}"
              class="mt-2 flex flex-wrap items-center gap-2">
            @csrf @method('PUT')
            <label class="text-xs text-slate-500" for="nota-{{ $respuesta['answer_id'] }}">Puntos</label>
            <input id="nota-{{ $respuesta['answer_id'] }}"
                   type="number" name="awarded_points"
                   min="0" max="{{ $stat['points'] }}" step="0.5"
                   value="{{ $respuesta['awarded_points'] ?? 0 }}"
                   class="input w-20 py-1 text-center tabular-nums">
            <span class="text-xs text-slate-500">de {{ rtrim(rtrim(number_format($stat['points'], 2, ',', ''), '0'), ',') }}</span>
            @if(($stat['sin_clave'] ?? false) && empty($respuesta['graded_at']))
                <span class="badge-warning">Sin revisar</span>
            @endif
            <button type="submit" class="btn-secondary min-h-0 px-3 py-1 text-xs">Guardar</button>
        </form>
    @endif
</li>
