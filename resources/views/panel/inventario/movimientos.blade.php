@extends('layouts.panel')
@section('titulo', 'Movimientos de inventario')

@php
    $tipos = ['entrada' => 'Entrada', 'venta' => 'Venta', 'ajuste' => 'Ajuste', 'merma' => 'Merma',
              'desempaque_salida' => 'Desempaque (sale)', 'desempaque_entrada' => 'Desempaque (entra)', 'empaque_salida' => 'Empaque (sale)', 'empaque_entrada' => 'Empaque (entra)', 'cancelacion' => 'Cancelación'];
@endphp

@section('contenido')
<form class="mb-4 flex flex-wrap items-end gap-3 rounded-xl bg-white p-4 shadow-sm">
    @if ($articulo)
        <input type="hidden" name="articulo" value="{{ $articulo->id }}">
        <div class="text-sm">Artículo<div class="font-medium">{{ $articulo->producto->nombre }} ({{ $articulo->unidadMedida->nombre }})
            <a href="{{ route('panel.movimientos', request()->except('articulo')) }}" class="ml-1 text-pink-700">✕</a></div></div>
    @endif
    <label class="text-sm">Tipo
        <select name="tipo" class="!w-48">
            <option value="">Todos</option>
            @foreach ($tipos as $k => $t)<option value="{{ $k }}" @selected(request('tipo') === $k)>{{ $t }}</option>@endforeach
        </select>
    </label>
    <label class="text-sm">Desde <input type="date" name="desde" value="{{ request('desde') }}" class="!w-40"></label>
    <label class="text-sm">Hasta <input type="date" name="hasta" value="{{ request('hasta') }}" class="!w-40"></label>
    <button class="rounded-lg border px-4 py-2">Filtrar</button>
</form>

<div class="overflow-x-auto rounded-xl bg-white shadow-sm">
    <table class="w-full text-sm">
        <thead class="bg-stone-50 text-left text-stone-500">
            <tr class="[&>th]:px-3 [&>th]:py-2"><th>Fecha</th><th>Producto</th><th>Tipo</th><th class="text-right">Cantidad</th><th class="text-right">Stock después</th><th>Cómo</th><th>Quién</th><th>Nota</th></tr>
        </thead>
        <tbody class="divide-y divide-stone-100">
        @forelse ($movs as $m)
            <tr class="[&>td]:px-3 [&>td]:py-2">
                <td class="whitespace-nowrap">{{ $m->fecha->format('d/m/Y H:i') }}</td>
                <td><a href="{{ route('panel.movimientos', ['articulo' => $m->articulo_id]) }}" class="hover:underline">{{ $m->articulo->producto->nombre }}</a>
                    <span class="text-stone-500">{{ $m->articulo->unidadMedida->abreviatura }}</span></td>
                <td>{{ $tipos[$m->tipo] ?? $m->tipo }}</td>
                <td class="text-right font-medium {{ $m->cantidad < 0 ? 'text-red-600' : 'text-green-700' }}">{{ $m->cantidad > 0 ? '+' : '' }}{{ +$m->cantidad }}</td>
                <td class="text-right">{{ +$m->stock_resultante }}</td>
                <td>{{ $m->metodo === 'manual' ? 'Manual' : 'Escaneo' }}</td>
                <td>{{ $m->usuario?->nombre ?? '—' }}</td>
                <td class="text-stone-600">
                    @if ($m->venta)
                        <button type="button" @click="$dispatch('ver-venta', @js(route('panel.ventas.detalle', $m->venta)))"
                                class="mr-1 rounded border border-pink-200 bg-pink-50 px-1.5 py-0.5 font-mono text-xs text-pink-700 hover:bg-pink-100"
                                title="Ver detalle de la venta">🧾 {{ $m->venta->folio }}</button>
                    @endif
                    {{ $m->nota }}
                </td>
            </tr>
        @empty
            <tr><td colspan="8" class="px-3 py-6 text-stone-500">Sin movimientos.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
<div class="mt-4">{{ $movs->links() }}</div>
@include('panel.ventas._modal')
@endsection
