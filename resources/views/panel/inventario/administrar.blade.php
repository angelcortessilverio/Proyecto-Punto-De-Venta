@extends('layouts.panel')
@section('titulo', 'Ajustes de inventario')

@section('contenido')
@if ($errors->any())
    <div class="mb-4 rounded-lg border border-red-300 bg-red-50 px-4 py-3 text-red-800">{{ $errors->first() }}</div>
@endif
<form method="GET" class="mb-4 flex flex-wrap items-end gap-3 rounded-xl bg-white p-4 shadow-sm">
    <label class="block text-sm">Buscar producto o código
        <input name="q" value="{{ request('q') }}" placeholder="Nombre o código de barras" class="!w-72">
    </label>
    <label class="flex items-center gap-2 pb-2 text-sm"><input type="checkbox" name="bajos" value="1" class="!w-4" @checked(request('bajos'))> Solo con stock bajo</label>
    <button class="rounded-lg bg-pink-600 px-4 py-2 text-white hover:bg-pink-700">Filtrar</button>
    <a href="{{ route('panel.inventario.ajustes') }}" class="ml-auto pb-2 text-sm text-pink-700 hover:underline">Desempacar, empaquetar y merma →</a>
</form>

<div class="overflow-x-auto rounded-xl bg-white shadow-sm">
    <table class="w-full text-sm">
        <thead class="bg-stone-50 text-left text-stone-500">
            <tr class="[&>th]:px-3 [&>th]:py-2"><th>Producto</th><th>Código</th><th class="text-right">Stock</th><th class="text-right">Apartado</th><th>Conteo real</th><th>Stock mín.</th><th>Motivo</th><th></th></tr>
        </thead>
        <tbody class="divide-y divide-stone-100">
        @forelse ($articulos as $a)
            <tr class="[&>td]:px-3 [&>td]:py-2 {{ (float) $a->stock <= (float) $a->stock_minimo ? 'bg-amber-50' : '' }}">
                <td><b>{{ $a->producto->nombre }}</b> <span class="text-stone-500">{{ $a->unidadMedida->nombre }}</span></td>
                <td class="font-mono text-xs">{{ $a->codigo_barras }}</td>
                <td class="text-right font-semibold">{{ +$a->stock }}</td>
                <td class="text-right">{{ +$a->stock_apartado }}</td>
                <td><form id="adj-{{ $a->id }}" method="POST" action="{{ route('panel.admin.inventario.guardar', $a) }}">@csrf<input name="conteo" type="number" step="0.001" min="0" value="{{ +$a->stock }}" required class="!mt-0 !w-24 !py-1"></form></td>
                <td><input form="adj-{{ $a->id }}" name="stock_minimo" type="number" step="0.001" min="0" value="{{ +$a->stock_minimo }}" class="!mt-0 !w-20 !py-1"></td>
                <td><input form="adj-{{ $a->id }}" name="nota" maxlength="200" placeholder="Ej. conteo físico" class="!mt-0 !w-44 !py-1"></td>
                <td class="text-right"><button form="adj-{{ $a->id }}" class="text-pink-700 hover:underline">Guardar</button></td>
            </tr>
        @empty
            <tr><td colspan="8" class="px-3 py-6 text-center text-stone-500">No hay artículos con ese filtro.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
<div class="mt-4">{{ $articulos->links() }}</div>
<p class="mt-3 text-xs text-stone-500">Escribe el conteo real y guarda: el sistema registra la diferencia en Movimientos como ajuste. Las filas amarillas están en o por debajo de su stock mínimo.</p>
@endsection
