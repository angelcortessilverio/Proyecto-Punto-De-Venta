@extends('layouts.panel')
@section('titulo', 'Usuarios del panel')

@section('contenido')
<div class="mb-4 text-right">
    <a href="{{ route('panel.usuarios.create') }}" class="rounded-lg bg-pink-600 px-4 py-2 text-white hover:bg-pink-700">+ Nuevo usuario</a>
</div>
<div class="overflow-x-auto rounded-xl bg-white shadow-sm">
    <table class="w-full text-sm">
        <thead class="bg-stone-50 text-left text-stone-500">
            <tr class="[&>th]:px-4 [&>th]:py-2"><th>Nombre</th><th>Usuario</th><th>Correo</th><th>Rol</th><th>Estado</th><th></th></tr>
        </thead>
        <tbody class="divide-y divide-stone-100">
        @foreach ($usuarios as $u)
            <tr class="[&>td]:px-4 [&>td]:py-2 {{ $u->activo ? '' : 'text-stone-400' }}">
                <td class="font-medium">{{ $u->nombre }} @if ($u->is(auth()->user()))<span class="text-xs text-pink-700">(tú)</span>@endif</td>
                <td class="font-mono">{{ $u->usuario }}</td>
                <td>{{ $u->correo ?? '—' }}</td>
                <td>{{ $u->rol->nombre }}</td>
                <td>{{ $u->activo ? 'Activo' : 'Desactivado' }}</td>
                <td class="text-right">
                    @if ($u->rol->nivel < \App\Models\Rol::ADMINISTRADOR || auth()->user()->tieneNivel(\App\Models\Rol::ADMINISTRADOR))
                        <a href="{{ route('panel.usuarios.edit', $u) }}" class="text-pink-700 hover:underline">Editar</a>
                    @endif
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
</div>
<p class="mt-3 text-sm text-stone-500">Los usuarios no se borran para conservar su historial; desactívalos para quitarles el acceso.</p>
@endsection
