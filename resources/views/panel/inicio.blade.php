@extends('layouts.panel')
@section('titulo', 'Inicio')

@section('contenido')
<div class="grid gap-4 sm:grid-cols-3">
    <div class="rounded-xl bg-white p-5 shadow-sm">
        <div class="text-sm text-stone-500">Productos activos</div>
        <div class="mt-1 text-3xl font-semibold">{{ $totalProductos }}</div>
    </div>
    <div class="rounded-xl bg-white p-5 shadow-sm">
        <div class="text-sm text-stone-500">Artículos (pieza, caja, bolsa…)</div>
        <div class="mt-1 text-3xl font-semibold">{{ $totalArticulos }}</div>
    </div>
    <a href="{{ route('panel.entrada') }}" class="flex items-center justify-center rounded-xl bg-pink-600 p-5 text-lg font-medium text-white shadow-sm hover:bg-pink-700">
        Registrar entrada de mercancía →
    </a>
</div>

<section class="mt-6 rounded-xl bg-white p-5 shadow-sm">
    <h2 class="font-semibold">Stock bajo (en o por debajo del mínimo)</h2>
    @if ($bajoStock->isEmpty())
        <p class="mt-2 text-sm text-stone-500">Nada por ahora.</p>
    @else
        <table class="mt-3 w-full text-sm">
            <thead class="text-left text-stone-500"><tr><th class="py-1">Producto</th><th>UM</th><th>Código</th><th class="text-right">Stock</th><th class="text-right">Mínimo</th></tr></thead>
            <tbody class="divide-y divide-stone-100">
            @foreach ($bajoStock as $a)
                <tr>
                    <td class="py-1.5">{{ $a->producto->nombre }}</td>
                    <td>{{ $a->unidadMedida->abreviatura }}</td>
                    <td class="font-mono text-xs">{{ $a->codigo_barras }}</td>
                    <td class="text-right font-medium text-red-600">{{ +$a->stock }}</td>
                    <td class="text-right">{{ +$a->stock_minimo }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    @endif
</section>
@endsection
