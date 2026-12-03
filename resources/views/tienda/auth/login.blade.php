@extends('layouts.tienda')
@section('titulo', 'Entrar')

@section('contenido')
<form method="POST" action="{{ route('tienda.login') }}" class="mx-auto mt-6 max-w-sm space-y-4 rounded-2xl bg-white p-8 shadow-sm">
    @csrf
    <h1 class="text-xl font-bold">Entra a tu cuenta</h1>
    @error('correo')<div class="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700">{{ $message }}</div>@enderror
    <label class="block text-sm">Correo
        <input type="email" name="correo" value="{{ old('correo') }}" required autofocus autocomplete="email">
    </label>
    <label class="block text-sm">Contraseña
        <input type="password" name="password" required autocomplete="current-password">
    </label>
    <div class="flex items-center justify-between text-sm">
        <label class="flex items-center gap-2"><input type="checkbox" name="recordar" value="1"> Recordarme</label>
        <a href="{{ route('tienda.password.request') }}" class="text-[var(--primario)] underline">¿Olvidaste tu contraseña?</a>
    </div>
    <button class="w-full rounded-lg bg-[var(--primario)] py-2.5 font-medium text-white">Entrar</button>
    <p class="text-center text-sm">¿No tienes cuenta? <a href="{{ route('tienda.registro') }}" class="text-[var(--primario)] underline">Crea una</a></p>
</form>
@endsection
