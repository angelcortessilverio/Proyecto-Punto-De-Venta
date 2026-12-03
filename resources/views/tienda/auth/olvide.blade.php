@extends('layouts.tienda')
@section('titulo', 'Recuperar contraseña')

@section('contenido')
<form method="POST" action="{{ route('tienda.password.email') }}" class="mx-auto mt-6 max-w-sm space-y-4 rounded-2xl bg-white p-8 shadow-sm">
    @csrf
    <h1 class="text-xl font-bold">¿Olvidaste tu contraseña?</h1>
    <p class="text-sm text-stone-500">Escribe el correo de tu cuenta y te mandamos un enlace para crear una nueva.</p>
    @error('correo')<div class="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700">{{ $message }}</div>@enderror
    <label class="block text-sm">Correo
        <input type="email" name="correo" value="{{ old('correo') }}" required autofocus autocomplete="email">
    </label>
    <button class="w-full rounded-lg bg-[var(--primario)] py-2.5 font-medium text-white">Enviar enlace</button>
    <p class="text-center text-sm"><a href="{{ route('tienda.login') }}" class="text-[var(--primario)] underline">Volver a entrar</a></p>
</form>
@endsection
