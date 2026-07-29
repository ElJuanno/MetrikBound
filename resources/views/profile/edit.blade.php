@extends('layouts.app')
@section('title', 'Cuenta')

@section('content')
<div class="page-shell max-w-5xl">
    <div>
        <h1 class="page-title">Tu <span class="page-title-soft">cuenta</span></h1>
        <p class="page-subtitle">Actualiza tus datos de acceso y la informacion asociada a tu workspace.</p>
    </div>

    <div class="grid gap-5">
        <section class="card p-6">
            @include('profile.partials.update-profile-information-form')
        </section>

        <section class="card p-6">
            @include('profile.partials.update-password-form')
        </section>

        <section class="rounded-lg border border-red-200 bg-white p-6">
            @include('profile.partials.delete-user-form')
        </section>
    </div>
</div>
@endsection
