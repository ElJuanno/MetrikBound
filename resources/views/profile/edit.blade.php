@extends('layouts.app')
@section('title', 'Cuenta')

@section('content')
<div class="page-shell max-w-5xl">
    <div>
        <h1 class="page-title">Tu <span class="page-title-soft">cuenta</span></h1>
        <p class="page-subtitle">Actualiza tus datos de acceso y la información asociada a tu cuenta.</p>
    </div>

    <div class="grid gap-5">
        <section class="card p-6">
            @include('profile.partials.update-profile-information-form')
        </section>

        <section class="card p-6">
            @include('profile.partials.update-password-form')
        </section>

        {{-- La zona irreversible se marca con filete, no rodeandola de color:
             el acento senala, no tine superficies. --}}
        <section class="card border-l-2 border-l-accent-600">
            @include('profile.partials.delete-user-form')
        </section>
    </div>
</div>
@endsection
