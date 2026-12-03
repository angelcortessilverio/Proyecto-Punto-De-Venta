@extends('layouts.panel')
@section('titulo', 'Pedidos especiales')

@php $dinero = fn ($n) => '$'.number_format((float) $n, 2); @endphp

@section('contenido')
<div class="mb-4 flex flex-wrap items-center gap-2">
    @foreach ($pestanas as $clave => [$texto, $estados])
        @php $n = collect($estados)->sum(fn ($e) => $conteos[$e] ?? 0); @endphp
        <a href="{{ route('panel.especiales.index', ['ver' => $clave]) }}"
           class="rounded-full px-4 py-1.5 text-sm {{ $pestana === $clave ? 'bg-pink-600 text-white' : 'bg-white text-stone-700 shadow-sm hover:bg-stone-50' }}">
            {{ $texto }} <span class="ml-1 opacity-75">{{ $n }}</span>
        </a>
    @endforeach
    <a href="{{ route('panel.especiales.create') }}" class="ml-auto rounded-lg bg-pink-600 px-4 py-2 text-sm text-white hover:bg-pink-700">+ Pedido especial en mostrador</a>
</div>

<x-refrescable id="lista-especiales" tipos="especiales">
<div class="grid gap-6 lg:grid-cols-3">
    <div class="overflow-x-auto rounded-xl bg-white shadow-sm lg:col-span-2">
        <table class="w-full text-sm">
            <thead class="bg-stone-50 text-left text-stone-500">
                <tr class="[&>th]:px-4 [&>th]:py-2"><th>Folio</th><th>Cliente</th><th>Qué pidió</th><th>Entrega</th><th>Estado</th><th class="text-right">Total</th><th></th></tr>
            </thead>
            <tbody class="divide-y divide-stone-100">
            @forelse ($pedidos as $p)
                <tr class="[&>td]:px-4 [&>td]:py-2">
                    <td class="font-mono font-medium">{{ $p->folio }}</td>
                    <td>{{ $p->nombre_contacto }}<div class="text-xs text-stone-500">{{ $p->telefono_contacto }}</div></td>
                    <td class="max-w-56"><div class="truncate">{{ $p->descripcion }}</div><div class="text-xs text-stone-500">{{ $p->cantidad }} pza(s){{ $p->temporada ? ' · '.$p->temporada->titulo : '' }}</div></td>
                    <td class="whitespace-nowrap {{ $p->activo() && $p->fecha_entrega->isPast() ? 'font-medium text-red-600' : '' }}">
                        {{ $p->fecha_entrega->translatedFormat('D d/m H:i') }}<div class="text-xs">{{ $p->fecha_entrega->diffForHumans() }}</div></td>
                    <td><x-estado-especial :p="$p" /></td>
                    <td class="whitespace-nowrap text-right">{{ $p->precio_total ? $dinero($p->precio_total) : '—' }}
                        @if ($p->precio_total)<div class="text-xs text-stone-500">pagado {{ $dinero($p->pagado) }}</div>@endif</td>
                    <td class="text-right"><a href="{{ route('panel.especiales.show', $p) }}" class="rounded-lg border border-pink-200 px-3 py-1 text-pink-700 hover:bg-pink-50">Abrir</a></td>
                </tr>
            @empty
                <tr><td colspan="7" class="px-4 py-8 text-center text-stone-500">No hay pedidos aquí.</td></tr>
            @endforelse
            </tbody>
        </table>
        <div class="p-3">{{ $pedidos->links() }}</div>
    </div>

    <aside class="h-fit rounded-xl bg-white p-5 shadow-sm">
        <h2 class="font-semibold">📅 Entregas de los próximos 14 días</h2>
        @forelse ($agenda as $dia => $lista)
            <div class="mt-3">
                <div class="text-sm font-medium {{ $dia === today()->toDateString() ? 'text-pink-700' : '' }}">
                    {{ \Carbon\Carbon::parse($dia)->translatedFormat('l d \d\e F') }} <span class="text-stone-400">({{ $lista->count() }})</span></div>
                @foreach ($lista as $p)
                    <a href="{{ route('panel.especiales.show', $p) }}" class="mt-1 flex items-center justify-between gap-2 rounded-lg bg-stone-50 px-3 py-1.5 text-sm hover:bg-pink-50">
                        <span class="truncate">{{ $p->fecha_entrega->format('H:i') }} · {{ $p->nombre_contacto }} · {{ $p->cantidad }} pza(s)</span>
                        <x-estado-especial :p="$p" />
                    </a>
                @endforeach
            </div>
        @empty
            <p class="mt-2 text-sm text-stone-500">Nada por entregar en estos días.</p>
        @endforelse
    </aside>
</div>
</x-refrescable>
@endsection
