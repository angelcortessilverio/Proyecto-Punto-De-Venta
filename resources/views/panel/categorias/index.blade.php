@extends('layouts.panel')
@section('titulo', 'Categorías')

@section('contenido')
<div class="grid gap-6 lg:grid-cols-3">
    <form method="POST" action="{{ route('panel.categorias.store') }}" class="space-y-3 rounded-xl bg-white p-5 shadow-sm">
        @csrf
        <h2 class="font-semibold">Nueva categoría</h2>
        <label class="block">
            <span class="text-sm">Nombre</span>
            <input name="nombre" value="{{ old('nombre') }}" required class="mt-1 w-full rounded-lg border-stone-300">
        </label>
        <label class="block">
            <span class="text-sm">Dentro de (opcional)</span>
            <select name="padre_id" class="mt-1 w-full rounded-lg border-stone-300">
                <option value="">— Categoría principal —</option>
                @foreach ($principales as $p)
                    <option value="{{ $p->id }}" @selected(old('padre_id') == $p->id)>{{ $p->nombre }}</option>
                @endforeach
            </select>
        </label>
        <input type="hidden" name="activo" value="1">
        <button class="rounded-lg bg-pink-600 px-4 py-2 text-white hover:bg-pink-700">Agregar</button>
    </form>

    <div class="rounded-xl bg-white p-5 shadow-sm lg:col-span-2">
        <table class="w-full text-sm">
            <thead class="text-left text-stone-500"><tr class="[&>th]:px-3"><th class="py-1">Nombre</th><th class="text-right">Productos</th><th>Estado</th><th></th></tr></thead>
            <tbody class="divide-y divide-stone-100">
            @forelse ($categorias as $c)
                <tr class="[&>td]:px-3">
                    <td class="py-2 {{ $c->padre_id ? 'pl-6 text-stone-600' : 'font-medium' }}">
                        {{ $c->padre_id ? '└ ' : '' }}{{ $c->nombre }}
                    </td>
                    <td class="text-right">{{ $c->productos_count }}</td>
                    <td>{!! $c->activo ? '<span class="text-green-700">Activa</span>' : '<span class="text-stone-400">Inactiva</span>' !!}</td>
                    <td class="space-x-2 text-right">
                        <a href="{{ route('panel.categorias.edit', $c) }}" class="text-pink-700 hover:underline">Editar</a>
                        <form method="POST" action="{{ route('panel.categorias.destroy', $c) }}" class="inline" onsubmit="return confirm('¿Borrar la categoría {{ $c->nombre }}?')">
                            @csrf @method('DELETE')
                            <button class="text-red-600 hover:underline">Borrar</button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="4" class="py-4 text-stone-500">Aún no hay categorías.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>

{{-- Marcas --}}
<section class="mt-8">
    <h2 class="text-lg font-semibold">Marcas</h2>
    <p class="text-sm text-stone-600">La categoría dice <b>qué es</b> (Dulces, Enlatados, Juguetes…); la marca dice <b>de quién es</b> (Vero, Ricolino, La Costeña…).
        En el producto eliges ambas. También puedes crearlas ahí mismo desde el alta de producto.</p>
    <div class="mt-3 grid gap-6 lg:grid-cols-3">
        <form method="POST" action="{{ route('panel.marcas.store') }}" class="h-fit space-y-3 rounded-xl bg-white p-5 shadow-sm">
            @csrf
            <h3 class="font-semibold">Nueva marca</h3>
            <label class="block text-sm">Nombre<input name="nombre" required placeholder="Ej. Vero"></label>
            <button class="rounded-lg bg-pink-600 px-4 py-2 text-white hover:bg-pink-700">Agregar</button>
        </form>
        <div class="rounded-xl bg-white p-5 shadow-sm lg:col-span-2">
            <table class="w-full text-sm">
                <thead class="text-left text-stone-500"><tr class="[&>th]:px-2 [&>th]:py-1"><th>Marca</th><th class="text-right">Productos</th><th>Activa</th><th></th></tr></thead>
                <tbody class="divide-y divide-stone-100">
                @forelse ($marcas as $m)
                    <tr class="[&>td]:px-2 [&>td]:py-1.5">
                        <td>
                            <form id="marca-{{ $m->id }}" method="POST" action="{{ route('panel.marcas.update', $m) }}">@csrf @method('PUT')
                                <input name="nombre" value="{{ $m->nombre }}" class="!mt-0 !py-1">
                            </form>
                        </td>
                        <td class="text-right">{{ $m->productos_count }}</td>
                        <td><input type="hidden" form="marca-{{ $m->id }}" name="activo" value="0"><input type="checkbox" form="marca-{{ $m->id }}" name="activo" value="1" @checked($m->activo)></td>
                        <td class="whitespace-nowrap text-right">
                            <button form="marca-{{ $m->id }}" class="text-pink-700 hover:underline">Guardar</button>
                            <form method="POST" action="{{ route('panel.marcas.destroy', $m) }}" class="ml-2 inline" onsubmit="return confirm('¿Borrar la marca {{ $m->nombre }}?')">
                                @csrf @method('DELETE')<button class="text-red-600 hover:underline">Borrar</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="px-2 py-4 text-stone-500">Aún no hay marcas.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</section>
@endsection
