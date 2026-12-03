@extends('layouts.panel')
@section('titulo', 'Ventas del día')

@php $dinero = fn ($n) => '$'.number_format((float) $n, 2); @endphp

@section('contenido')
<form method="GET" class="mb-4 flex items-end gap-2">
    <label class="text-sm">Fecha
        <input type="date" name="fecha" value="{{ $fecha->toDateString() }}" max="{{ today()->toDateString() }}" onchange="this.form.submit()">
    </label>
</form>

<div class="grid gap-4 sm:grid-cols-4">
    <div class="rounded-xl bg-stone-900 p-5 text-white shadow-sm">
        <div class="text-sm text-stone-400">Total del día</div>
        <div class="text-3xl font-semibold">{{ $dinero($total) }}</div>
        <div class="text-sm text-stone-400">{{ $ventas->where('estado', 'completada')->count() }} ventas</div>
    </div>
    @foreach (['efectivo' => 'Efectivo', 'tarjeta' => 'Tarjeta', 'transferencia' => 'Transferencia'] as $m => $t)
        <div class="rounded-xl bg-white p-5 shadow-sm">
            <div class="text-sm text-stone-500">{{ $t }}</div>
            <div class="text-2xl font-semibold">{{ $dinero($porMetodo[$m] ?? 0) }}</div>
        </div>
    @endforeach
</div>

<div class="mt-6 grid gap-6 lg:grid-cols-3">
    <div class="overflow-x-auto rounded-xl bg-white shadow-sm lg:col-span-2">
        <table class="w-full text-sm">
            <thead class="bg-stone-50 text-left text-stone-500">
                <tr class="[&>th]:px-3 [&>th]:py-2"><th>Folio</th><th>Hora</th><th>Origen</th><th>Atendió</th><th>Pago</th><th class="text-right">Total</th><th></th></tr>
            </thead>
            <tbody class="divide-y divide-stone-100">
            @forelse ($ventas as $v)
                <tr class="[&>td]:px-3 [&>td]:py-2 {{ $v->estado === 'cancelada' ? 'text-stone-400 line-through' : '' }}">
                    <td><button type="button" @click="$dispatch('ver-venta', @js(route('panel.ventas.detalle', $v)))" class="font-mono text-pink-700 hover:underline">{{ $v->folio }}</button></td>
                    <td>{{ $v->fecha->format('H:i') }}</td>
                    <td>{{ $v->pedido ? 'Pedido '.$v->pedido->folio : 'Mostrador' }}</td>
                    <td>{{ $v->usuario->nombre }}</td>
                    <td class="capitalize">{{ $v->metodo_pago }}</td>
                    <td class="text-right font-medium">{{ $dinero($v->total) }}</td>
                    <td class="whitespace-nowrap text-right no-underline">
                        <a href="{{ route('panel.ventas.ticket', [$v, 'ver' => 1]) }}" target="_blank" class="text-pink-700 hover:underline">Ver</a> · <a href="{{ route('panel.ventas.ticket', $v) }}" target="_blank" class="text-pink-700 hover:underline">Imprimir</a>
                        @if ($v->estado === 'completada' && auth()->user()->tieneNivel(\App\Models\Rol::ENCARGADO))
                            <form method="POST" action="{{ route('panel.ventas.cancelar', $v) }}" class="ml-2 inline"
                                  onsubmit="const m = prompt('¿Cancelar la venta {{ $v->folio }}? Escribe el motivo:'); if (m === null) return false; this.motivo.value = m;">
                                @csrf <input type="hidden" name="motivo">
                                <button class="text-red-600 hover:underline">Cancelar</button>
                            </form>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="7" class="px-3 py-6 text-stone-500">No hay ventas este día.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>

    <div class="rounded-xl bg-white p-5 shadow-sm">
        <h2 class="font-semibold">Lo más vendido</h2>
        <ol class="mt-3 space-y-2 text-sm">
            @forelse ($masVendidos as $m)
                <li class="flex justify-between gap-2"><span>{{ $m->nombre }} <span class="text-stone-500">{{ +$m->cantidad }} {{ $m->um }}</span></span><span>{{ $dinero($m->total) }}</span></li>
            @empty
                <li class="text-stone-500">Sin datos.</li>
            @endforelse
        </ol>
    </div>
</div>
@include('panel.ventas._modal')
@endsection
