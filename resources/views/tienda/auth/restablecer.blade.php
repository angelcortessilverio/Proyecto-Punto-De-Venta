@extends('layouts.tienda')
@section('titulo', 'Nueva contraseña')

@section('contenido')
<form method="POST" action="{{ route('tienda.password.update') }}" class="mx-auto mt-6 max-w-sm space-y-4 rounded-2xl bg-white p-8 shadow-sm">
    @csrf
    <input type="hidden" name="token" value="{{ $token }}">
    <h1 class="text-xl font-bold">Crea tu nueva contraseña</h1>
    @if ($errors->any())
        <ul class="list-inside list-disc rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
    @endif
    <label class="block text-sm">Correo
        <input type="email" name="correo" value="{{ old('correo', $correo) }}" required autocomplete="email">
    </label>
    <label class="block text-sm">Nueva contraseña (mínimo 8 caracteres)
        <input type="password" name="password" required autofocus autocomplete="new-password">
    </label>
    <label class="block text-sm">Repítela
        <input type="password" name="password_confirmation" required autocomplete="new-password">
    </label>
    <button class="w-full rounded-lg bg-[var(--primario)] py-2.5 font-medium text-white">Guardar contraseña</button>
</form>
@endsection
