@extends('layouts.panel')
@section('titulo', 'Unidades de medida')

@section('contenido')
@if ($errors->any())
    <div class="mb-4 rounded-lg border border-red-300 bg-red-50 px-4 py-3 text-red-800">{{ $errors->first() }}</div>
@endif
<div class="grid gap-6 lg:grid-cols-3">
    <form method="POST" action="{{ route('panel.unidades.store') }}" class="h-fit space-y-3 rounded-xl bg-white p-5 shadow-sm">
        @csrf
        <h2 class="font-semibold">Nueva unidad</h2>
        <label class="block text-sm">Nombre<input name="nombre" value="{{ old('nombre') }}" required placeholder="Ej. Bolsa"></label>
        <label class="block text-sm">Abreviatura<input name="abreviatura" value="{{ old('abreviatura') }}" required maxlength="10" placeholder="Ej. bol"></label>
        <button class="rounded-lg bg-pink-600 px-4 py-2 text-white hover:bg-pink-700">Agregar</button>
        <p class="text-xs text-stone-500">Es lo que eliges como «Unidad de medida» al registrar un artículo y lo que aparece en «Contiene». Las inactivas ya no se ofrecen al crear artículos.</p>
    </form>

    <div class="rounded-xl bg-white p-5 shadow-sm lg:col-span-2">
        <table class="w-full text-sm">
            <thead class="text-left text-stone-500"><tr class="[&>th]:px-2 [&>th]:py-1"><th>Nombre</th><th>Abrev.</th><th class="text-right">Artículos</th><th class="text-right">Contenido en</th><th>Activa</th><th></th></tr></thead>
            <tbody class="divide-y divide-stone-100">
            @foreach ($unidades as $u)
                <tr class="[&>td]:px-2 [&>td]:py-1.5">
                    <td><form id="um-{{ $u->id }}" method="POST" action="{{ route('panel.unidades.update', $u) }}">@csrf @method('PUT')<input name="nombre" value="{{ $u->nombre }}" required class="!mt-0 !py-1"></form></td>
                    <td><input form="um-{{ $u->id }}" name="abreviatura" value="{{ $u->abreviatura }}" required maxlength="10" class="!mt-0 !w-24 !py-1"></td>
                    <td class="text-right">{{ $u->articulos_count }}</td>
                    <td class="text-right">{{ $contiene[$u->id] ?? 0 }}</td>
                    <td><input type="hidden" form="um-{{ $u->id }}" name="activo" value="0"><input type="checkbox" form="um-{{ $u->id }}" name="activo" value="1" @checked($u->activo)></td>
                    <td class="whitespace-nowrap text-right">
                        <button form="um-{{ $u->id }}" class="text-pink-700 hover:underline">Guardar</button>
                        <form method="POST" action="{{ route('panel.unidades.destroy', $u) }}" class="ml-2 inline" onsubmit="return confirm('¿Borrar la unidad {{ $u->nombre }}?')">
                            @csrf @method('DELETE')<button class="text-red-600 hover:underline">Borrar</button>
                        </form>
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
        <p class="mt-3 text-xs text-stone-500">Cambiar el nombre actualiza todos los artículos que la usan. Una unidad en uso no se puede borrar, solo desactivar.</p>
    </div>
</div>
@endsection
