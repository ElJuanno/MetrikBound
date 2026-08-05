@extends('layouts.app')
@section('title', 'Nueva encuesta')

@section('content')
<div class="page-shell max-w-5xl">
    <div class="grid gap-6 xl:grid-cols-[minmax(0,1fr)_340px]">
        <section>
            <h1 class="page-title">Nueva <span class="page-title-soft">encuesta</span></h1>
            <p class="page-subtitle">Primero define el objetivo. Después abrirás el builder para agregar preguntas, diseño y opciones de publicación.</p>

            <form method="POST" action="{{ route('surveys.store') }}" class="mt-7 card p-6 sm:p-8">
                @csrf

                <div class="space-y-5">
                    <div>
                        <label for="title" class="mb-2 block text-sm font-semibold text-slate-800">Título de la encuesta</label>
                        <input id="title" name="title" type="text" value="{{ old('title') }}" required placeholder="Ej. Satisfaccion despues de compra" class="input">
                        @error('title')
                            <p class="mt-2 border-l-2 border-accent-600 pl-3 text-sm text-accent-700">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="description" class="mb-2 block text-sm font-semibold text-slate-800">Descripción <span class="font-normal text-slate-500">(opcional)</span></label>
                        <textarea id="description" name="description" rows="5" placeholder="Explica para que sirve y que quieres medir." class="input">{{ old('description') }}</textarea>
                        @error('description')
                            <p class="mt-2 border-l-2 border-accent-600 pl-3 text-sm text-accent-700">{{ $message }}</p>
                        @enderror
                    </div>

                    <label class="flex gap-3 rounded-lg border border-slate-200 bg-slate-50 p-4">
                        <input type="checkbox" name="is_public" value="1" checked class="mt-1 h-4 w-4 rounded border-slate-300 text-slate-600 focus:ring-slate-300">
                        <span>
                            <span class="block text-sm font-semibold text-slate-900">Preparar para compartir con enlace</span>
                            <span class="mt-1 block text-sm text-slate-600">Podrás publicar o ajustar el acceso antes de enviarla.</span>
                        </span>
                    </label>
                </div>

                <div class="mt-6 flex flex-col gap-3 border-t border-slate-100 pt-5 sm:flex-row sm:justify-end">
                    <a href="{{ route('surveys.index') }}" class="btn-secondary">Cancelar</a>
                    <button type="submit" class="btn-primary">Crear y abrir builder</button>
                </div>
            </form>
        </section>

        <aside class="card p-6">
            <p class="label-eyebrow text-slate-700">Checklist</p>
            <div class="mt-5 space-y-4">
                @foreach([
                    ['title' => 'Objetivo', 'desc' => 'Que necesitas aprender?'],
                    ['title' => 'Audiencia', 'desc' => 'Quien respondera?'],
                    ['title' => 'Accion', 'desc' => 'Que haras con los datos?'],
                ] as $item)
                    <div class="flex gap-3">
                        <span class="mt-1 h-2.5 w-2.5 rounded-full bg-slate-400"></span>
                        <div>
                            <p class="text-sm font-semibold text-slate-950">{{ $item['title'] }}</p>
                            <p class="mt-1 text-sm text-slate-600">{{ $item['desc'] }}</p>
                        </div>
                    </div>
                @endforeach
            </div>
        </aside>
    </div>
</div>
@endsection
