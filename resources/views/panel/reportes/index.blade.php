@extends('layouts.panel')
@section('titulo', 'Reportes')

@php
    $dinero = fn ($n) => '$'.number_format((float) $n, 2);
    $total = (float) $totales->total;
    $margen = $total > 0 ? $utilidad / $total * 100 : 0;
    $maxDia = max(1, (float) $porDia->max('total'));
    $rango = ['desde' => $desde->toDateString(), 'hasta' => $hasta->toDateString()];
    $atajos = [
        'Hoy' => [today(), today()],
        'Ayer' => [today()->subDay(), today()->subDay()],
        'Esta semana' => [today()->startOfWeek(), today()],
        'Este mes' => [today()->startOfMonth(), today()],
        'Mes pasado' => [today()->subMonthNoOverflow()->startOfMonth(), today()->subMonthNoOverflow()->endOfMonth()],
    ];
@endphp

@section('contenido')
<form class="mb-4 flex flex-wrap items-end gap-3 rounded-xl bg-white p-4 shadow-sm">
    <label class="text-sm">Desde <input type="date" name="desde" value="{{ $rango['desde'] }}" class="!w-40"></label>
    <label class="text-sm">Hasta <input type="date" name="hasta" value="{{ $rango['hasta'] }}" class="!w-40"></label>
    <button class="rounded-lg bg-pink-600 px-4 py-2 text-white">Ver</button>
    <div class="flex flex-wrap gap-1 text-sm">
        @foreach ($atajos as $t => [$a, $b])
            <a href="{{ route('panel.reportes', ['desde' => $a->toDateString(), 'hasta' => $b->toDateString()]) }}" class="rounded-full border px-3 py-1 hover:bg-stone-50">{{ $t }}</a>
        @endforeach
    </div>
</form>

<div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
    <div class="rounded-xl bg-stone-900 p-5 text-white shadow-sm"><div class="text-sm text-stone-400">Ventas</div><div class="text-3xl font-semibold">{{ $dinero($total) }}</div><div class="text-sm text-stone-400">{{ $totales->ventas }} tickets</div></div>
    <div class="rounded-xl bg-white p-5 shadow-sm"><div class="text-sm text-stone-500">Utilidad (venta − costo)</div><div class="text-3xl font-semibold text-green-700">{{ $dinero($utilidad) }}</div><div class="text-sm text-stone-500">Margen {{ number_format($margen, 1) }}%</div></div>
    <div class="rounded-xl bg-white p-5 shadow-sm"><div class="text-sm text-stone-500">Ticket promedio</div><div class="text-3xl font-semibold">{{ $dinero($totales->ventas ? $total / $totales->ventas : 0) }}</div></div>
    <div class="rounded-xl bg-white p-5 shadow-sm"><div class="text-sm text-stone-500">Inventario actual</div><div class="text-xl font-semibold">{{ $dinero($inventario->a_costo) }} <span class="text-sm font-normal text-stone-500">a costo</span></div><div class="text-sm text-stone-500">{{ $dinero($inventario->a_precio) }} a precio de venta · {{ $inventario->bajo_minimo }} bajo mínimo</div></div>
</div>
<p class="mt-2 text-xs text-stone-500">La utilidad usa el costo registrado de cada artículo al momento de vender. Si un artículo no tiene costo capturado, su utilidad sale igual a la venta.</p>
@if ($especiales->pagos)<div class="mt-3 rounded-xl bg-violet-50 p-4 text-sm text-violet-900">🎁 Además, en este periodo se cobraron <b>{{ $dinero($especiales->total) }}</b> de <b>pedidos especiales</b> ({{ $especiales->pagos }} pagos entre anticipos, liquidaciones y devoluciones). Esos montos están en la caja pero no en las ventas de arriba, porque no son artículos del inventario. <a href="{{ route('panel.especiales.index') }}" class="underline">Ver pedidos especiales</a></div>@endif
@include('panel.reportes._graficas')

<div class="mt-6 grid gap-6 lg:grid-cols-3">
    <section class="rounded-xl bg-white p-5 shadow-sm lg:col-span-2">
        <div class="flex items-center justify-between"><h2 class="font-semibold">Ventas por día</h2>
            <a href="{{ route('panel.reportes', $rango + ['exportar' => 'dias']) }}" class="text-sm text-pink-700 hover:underline">⬇ Excel</a></div>
        <div class="mt-3 space-y-1.5 text-sm">
            @forelse ($porDia as $d)
                <div class="grid grid-cols-[5.5rem_1fr_6rem] items-center gap-2">
                    <span class="text-stone-500">{{ \Carbon\Carbon::parse($d->dia)->translatedFormat('D d/m') }}</span>
                    <div class="h-5 rounded bg-stone-100"><div class="h-5 rounded bg-pink-500" style="width: {{ round($d->total / $maxDia * 100, 1) }}%"></div></div>
                    <span class="text-right font-medium">{{ $dinero($d->total) }}</span>
                </div>
            @empty
                <p class="text-stone-500">Sin ventas en este periodo.</p>
            @endforelse
        </div>
    </section>

    <section class="space-y-5 rounded-xl bg-white p-5 shadow-sm">
        <div>
            <h2 class="font-semibold">Por canal</h2>
            @foreach ($porCanal as $c)<div class="mt-1 flex justify-between text-sm"><span>{{ $c->canal }} ({{ $c->ventas }})</span><b>{{ $dinero($c->total) }}</b></div>@endforeach
        </div>
        <div>
            <h2 class="font-semibold">Por forma de pago</h2>
            @foreach ($porMetodo as $m)<div class="mt-1 flex justify-between text-sm"><span class="capitalize">{{ $m->metodo_pago }} ({{ $m->ventas }})</span><b>{{ $dinero($m->total) }}</b></div>@endforeach
        </div>
        <div>
            <div class="flex items-center justify-between"><h2 class="font-semibold">Por empleado</h2>
                <a href="{{ route('panel.reportes', $rango + ['exportar' => 'empleados']) }}" class="text-sm text-pink-700 hover:underline">⬇ Excel</a></div>
            @foreach ($porEmpleado as $e)<div class="mt-1 flex justify-between text-sm"><span>{{ $e->nombre }} ({{ $e->ventas }})</span><b>{{ $dinero($e->total) }}</b></div>@endforeach
        </div>
    </section>
</div>

@include('panel.reportes._detalle')

<section class="mt-6 overflow-x-auto rounded-xl bg-white shadow-sm">
    <div class="flex items-center justify-between px-5 pt-4"><h2 class="font-semibold">Productos vendidos (de más a menos)</h2>
        <a href="{{ route('panel.reportes', $rango + ['exportar' => 'productos']) }}" class="text-sm text-pink-700 hover:underline">⬇ Excel</a></div>
    <table class="mt-2 w-full text-sm">
        <thead class="bg-stone-50 text-left text-stone-500">
            <tr class="[&>th]:px-4 [&>th]:py-2"><th>#</th><th>Producto</th><th class="text-right">Cantidad</th><th class="text-right">Vendido</th><th class="text-right">Utilidad</th><th class="text-right">Margen</th></tr>
        </thead>
        <tbody class="divide-y divide-stone-100">
        @forelse ($porProducto as $i => $p)
            <tr class="[&>td]:px-4 [&>td]:py-2">
                <td class="text-stone-400">{{ $i + 1 }}</td>
                <td>{{ $p->nombre }} <span class="text-stone-500">{{ $p->um }}</span></td>
                <td class="text-right">{{ +$p->cantidad }}</td>
                <td class="text-right font-medium">{{ $dinero($p->total) }}</td>
                <td class="text-right text-green-700">{{ $dinero($p->utilidad) }}</td>
                <td class="text-right">{{ $p->total > 0 ? number_format($p->utilidad / $p->total * 100, 1) : 0 }}%</td>
            </tr>
        @empty
            <tr><td colspan="6" class="px-4 py-6 text-stone-500">Sin ventas en este periodo.</td></tr>
        @endforelse
        </tbody>
    </table>
</section>

<section class="mt-6 rounded-xl bg-white p-5 shadow-sm">
    <h2 class="font-semibold">Con existencia pero sin ventas en el periodo</h2>
    <p class="text-sm text-stone-500">Candidatos para promoción o para dejar de surtir.</p>
    <div class="mt-3 grid gap-2 text-sm sm:grid-cols-2 lg:grid-cols-3">
        @forelse ($sinVentas as $a)
            <div class="flex justify-between rounded-lg bg-stone-50 px-3 py-2"><span>{{ $a->producto->nombre }} <span class="text-stone-500">{{ $a->unidadMedida->abreviatura }}</span></span><span>{{ +$a->stock }} en stock</span></div>
        @empty
            <p class="text-stone-500">Todo lo que tiene existencia se vendió al menos una vez. 👍</p>
        @endforelse
    </div>
</section>
@endsection
