@extends('layouts.app')
@section('title', 'Encuestas')

@section('content')
<div class="page-shell">
    <div class="flex flex-col gap-5 lg:flex-row lg:items-end lg:justify-between">
        <div>
            <h1 class="page-title">Encuestas <span class="page-title-soft">y borradores</span></h1>
            <p class="page-subtitle">Administra borradores, abre el builder y revisa que encuestas ya estan listas para compartir.</p>
        </div>
        <a href="{{ route('surveys.create') }}" class="btn-primary">Nueva encuesta</a>
    </div>

    <section class="card-flush">
        <div class="grid grid-cols-1 border-b border-slate-100 text-sm font-semibold text-slate-500 lg:grid-cols-[minmax(0,1fr)_120px_120px_260px]">
            <div class="px-6 py-4">Encuesta</div>
            <div class="hidden px-6 py-4 lg:block">Estado</div>
            <div class="hidden px-6 py-4 lg:block">Acceso</div>
            <div class="hidden px-6 py-4 text-right lg:block">Acciones</div>
        </div>

        <div class="divide-y divide-slate-100">
            @forelse($surveys as $s)
                <article class="entra grid gap-4 px-6 py-5 transition-colors hover:bg-slate-50 lg:grid-cols-[minmax(0,1fr)_120px_120px_260px] lg:items-center" style="--i: {{ $loop->index }}">
                    <div class="min-w-0">
                        {{-- Un examen y una encuesta se administran distinto — nota
                             de corte, una sola entrega, correccion — y hasta aqui
                             se veian iguales en la lista. --}}
                        <div class="flex min-w-0 items-center gap-2">
                            <h2 class="truncate text-base font-semibold text-slate-950">{{ $s->title }}</h2>
                            @if(\App\Support\QuizGrader::isQuiz($s->settings_json, $s->builder_state['blocks'] ?? []))
                                <span class="badge-primary shrink-0">Examen</span>
                            @endif
                        </div>
                        <p class="mt-1 text-sm text-slate-600">{{ Str::limit($s->description ?: 'Sin descripción. Agrega contexto en el builder para que sea clara.', 130) }}</p>
                    </div>

                    <div>
                        <x-estado-encuesta :survey="$s" />
                    </div>

                    <div>
                        <span class="badge-gray">{{ $s->is_public ? 'Pública' : 'Privada' }}</span>
                    </div>

                    {{-- Sin wrap: antes "Eliminar" caia a una segunda linea y
                         cada fila terminaba con una altura distinta. --}}
                    <div class="flex items-center justify-start gap-1 lg:justify-end">
                        <a href="{{ route('builder.edit', $s) }}" class="btn-secondary">Editar</a>
                        <form method="POST" action="{{ route('surveys.duplicate', $s) }}" class="inline">
                            @csrf
                            <button type="submit" class="btn-secondary">Duplicar</button>
                        </form>
                        <button onclick="confirmDelete({{ $s->id }}, '{{ addslashes($s->title) }}')" class="btn-ghost text-slate-500 hover:bg-accent-50 hover:text-accent-700" aria-label="Eliminar encuesta">
                            Eliminar
                        </button>
                    </div>
                </article>
            @empty
                <div class="p-10 text-center">
                    <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-lg bg-slate-100 text-2xl font-semibold text-slate-500">+</div>
                    <h2 class="mt-4 text-xl font-semibold text-slate-950">Todavía no tienes encuestas</h2>
                    <p class="mx-auto mt-2 max-w-md text-sm leading-6 text-slate-600">Crea la primera y abre el builder para agregar preguntas.</p>
                    <a href="{{ route('surveys.create') }}" class="btn-primary mt-5">Crear primera encuesta</a>
                </div>
            @endforelse
        </div>

        @if($surveys->hasPages())
            <div class="border-t border-slate-100 px-5 py-4">
                {{ $surveys->links() }}
            </div>
        @endif
    </section>
</div>

<div id="deleteModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-950/50 p-4 backdrop-blur-sm">
    <div class="w-full max-w-md rounded-lg bg-white p-6 shadow-2xl">
        <h3 class="text-lg font-semibold text-slate-950">Eliminar encuesta</h3>
        <p class="mt-2 text-sm leading-6 text-slate-600">Vas a eliminar "<span id="deleteSurveyTitle" class="font-semibold"></span>". Esta accion no se puede deshacer.</p>
        <div class="mt-6 flex gap-3">
            <button onclick="closeDeleteModal()" class="btn-secondary flex-1">Cancelar</button>
            <form id="deleteForm" method="POST" class="flex-1">
                @csrf
                @method('DELETE')
                <button type="submit" class="w-full rounded-md bg-accent-700 px-4 py-2.5 text-sm font-medium text-white transition-colors duration-150 hover:bg-accent-800">Eliminar</button>
            </form>
        </div>
    </div>
</div>

<script>
function confirmDelete(surveyId, surveyTitle) {
    document.getElementById('deleteSurveyTitle').textContent = surveyTitle;
    document.getElementById('deleteForm').action = `/surveys/${surveyId}`;
    document.getElementById('deleteModal').classList.remove('hidden');
    document.getElementById('deleteModal').classList.add('flex');
}

function closeDeleteModal() {
    document.getElementById('deleteModal').classList.add('hidden');
    document.getElementById('deleteModal').classList.remove('flex');
}
</script>
@endsection
