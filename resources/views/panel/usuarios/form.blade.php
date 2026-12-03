@extends('layouts.panel')
@section('titulo', $usuario->exists ? 'Editar usuario' : 'Nuevo usuario')

@php $yo = $usuario->exists && $usuario->is(auth()->user()); @endphp

@section('contenido')
<a href="{{ route('panel.usuarios.index') }}" class="text-sm text-pink-700 hover:underline">← Usuarios</a>
<form method="POST" action="{{ $usuario->exists ? route('panel.usuarios.update', $usuario) : route('panel.usuarios.store') }}"
      class="mt-3 grid max-w-2xl gap-4 rounded-xl bg-white p-6 shadow-sm sm:grid-cols-2">
    @csrf
    @if ($usuario->exists) @method('PUT') @endif

    <label class="block text-sm sm:col-span-2">Nombre completo
        <input name="nombre" value="{{ old('nombre', $usuario->nombre) }}" required autofocus>
    </label>
    <label class="block text-sm">Usuario (para entrar)
        <input name="usuario" value="{{ old('usuario', $usuario->usuario) }}" required autocomplete="off" class="font-mono">
    </label>
    <label class="block text-sm">Correo (opcional)
        <input type="email" name="correo" value="{{ old('correo', $usuario->correo) }}">
    </label>
    <label class="block text-sm">Rol
        <select name="rol_id" required @disabled($yo)>
            @foreach ($roles as $r)
                <option value="{{ $r->id }}" @selected(old('rol_id', $usuario->rol_id) == $r->id)>{{ $r->nombre }}</option>
            @endforeach
        </select>
        @if ($yo)<input type="hidden" name="rol_id" value="{{ $usuario->rol_id }}"><span class="text-xs text-stone-500">No puedes cambiar tu propio rol.</span>@endif
    </label>
    <div class="text-xs text-stone-600">
        @foreach ($roles as $r)<div><b>{{ $r->nombre }}:</b> {{ $r->descripcion }}</div>@endforeach
    </div>

    <fieldset class="grid gap-4 rounded-lg border border-stone-200 p-4 sm:col-span-2 sm:grid-cols-2">
        <legend class="px-1 text-sm font-medium">{{ $usuario->exists ? 'Cambiar contraseña (déjalo vacío para no cambiarla)' : 'Contraseña' }}</legend>
        <label class="block text-sm">Contraseña
            <input type="password" name="password" @required(! $usuario->exists) autocomplete="new-password">
        </label>
        <label class="block text-sm">Repítela
            <input type="password" name="password_confirmation" @required(! $usuario->exists) autocomplete="new-password">
        </label>
        <p class="text-xs text-stone-500 sm:col-span-2">Mínimo 10 caracteres, con letras y números.</p>
    </fieldset>

    <label class="flex items-center gap-2 text-sm sm:col-span-2">
        <input type="hidden" name="activo" value="{{ $yo ? 1 : 0 }}">
        <input type="checkbox" name="activo" value="1" @checked(old('activo', $usuario->activo)) @disabled($yo)> Activo (puede entrar al panel)
    </label>

    <div class="sm:col-span-2">
        <button class="rounded-lg bg-pink-600 px-5 py-2.5 text-white hover:bg-pink-700">{{ $usuario->exists ? 'Guardar' : 'Crear usuario' }}</button>
    </div>
</form>
@endsection
