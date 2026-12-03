@extends('layouts.tienda')
@section('titulo', 'Crear cuenta')

@section('contenido')
<form method="POST" action="{{ route('tienda.registro') }}" class="mx-auto mt-6 max-w-md space-y-4 rounded-2xl bg-white p-8 shadow-sm">
    @csrf
    <h1 class="text-xl font-bold">Crea tu cuenta</h1>
    <p class="text-sm text-stone-500">Para hacer pedidos y ver su estado.</p>
    @if ($errors->any())
        <ul class="list-inside list-disc rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
    @endif
    <label class="block text-sm">Nombre
        <input name="nombre" value="{{ old('nombre') }}" required autofocus autocomplete="name">
    </label>
    <label class="block text-sm">Teléfono (para avisarte de tu pedido)
        <input type="tel" name="telefono" value="{{ old('telefono') }}" required autocomplete="tel">
    </label>
    <label class="block text-sm">Correo
        <input type="email" name="correo" value="{{ old('correo') }}" required autocomplete="email">
    </label>
    <label class="block text-sm">Contraseña (mínimo 8 caracteres)
        <input type="password" name="password" required autocomplete="new-password">
    </label>
    <label class="block text-sm">Repite la contraseña
        <input type="password" name="password_confirmation" required autocomplete="new-password">
    </label>
    <button class="w-full rounded-lg bg-[var(--primario)] py-2.5 font-medium text-white">Crear cuenta</button>
    <p class="text-center text-sm">¿Ya tienes cuenta? <a href="{{ route('tienda.login') }}" class="text-[var(--primario)] underline">Entra</a></p>
</form>
@endsection
