@extends('layouts.panel')
@section('titulo', 'Pedidos en línea')

@section('contenido')
<div class="mb-4 flex flex-wrap items-center gap-2">
    @foreach ($pestanas as $clave => [$texto, $estados])
        @php $n = collect($estados)->sum(fn ($e) => $conteos[$e] ?? 0); @endphp
        <a href="{{ route('panel.pedidos.index', ['ver' => $clave]) }}"
           class="rounded-full px-4 py-1.5 text-sm {{ $pestana === $clave ? 'bg-pink-600 text-white' : 'bg-white text-stone-700 shadow-sm hover:bg-stone-50' }}">
            {{ $texto }} <span class="ml-1 opacity-75">{{ $n }}</span>
        </a>
    @endforeach
    <form class="ml-auto flex gap-2">
        <input type="hidden" name="ver" value="{{ $pestana }}">
        <input name="q" value="{{ $q }}" placeholder="Folio, cliente o teléfono" data-scan data-scan-submit class="!mt-0 !w-64">
    </form>
</div>

<x-refrescable id="lista-pedidos" tipos="pedidos">
<div class="overflow-x-auto rounded-xl bg-white shadow-sm">
    <table class="w-full text-sm">
        <thead class="bg-stone-50 text-left text-stone-500">
            <tr class="[&>th]:px-4 [&>th]:py-2"><th>Folio</th><th>Cliente</th><th>Estado</th><th>Pedido</th><th>{{ $pestana === 'activos' ? 'Vence' : 'Actualizado' }}</th><th class="text-right">Total</th><th></th></tr>
        </thead>
        <tbody class="divide-y divide-stone-100">
        @forelse ($pedidos as $p)
            @php $urgente = $pestana === 'activos' && $p->vence_en->diffInHours(now(), true) < 3; @endphp
            <tr class="[&>td]:px-4 [&>td]:py-2">
                <td class="font-mono font-medium">{{ $p->folio }}@if ($p->aviso_existencias) <span title="{{ $p->aviso_existencias }}" class="ml-1 cursor-help rounded bg-red-100 px-1.5 py-0.5 font-sans text-xs text-red-700">⚠ sin existencias</span>@endif</td>
                <td>{{ $p->cliente->nombre }}<div class="text-xs text-stone-500">{{ $p->cliente->telefono }}</div></td>
                <td><x-estado-pedido :estado="$p->estado" /></td>
                <td>{{ $p->creado_en->format('d/m H:i') }}<div class="text-xs text-stone-500">{{ $p->detalles_count }} producto(s)</div></td>
                <td class="{{ $urgente ? 'font-medium text-red-600' : '' }}">
                    @if ($pestana === 'activos')
                        {{ $p->vence_en->format('d/m H:i') }}<div class="text-xs">{{ $p->vence_en->diffForHumans() }}</div>
                    @else
                        {{ $p->modificado_en?->format('d/m H:i') }}
                    @endif
                </td>
                <td class="text-right font-medium">${{ number_format($p->total, 2) }}</td>
                <td class="text-right"><a href="{{ route('panel.pedidos.show', $p) }}" class="rounded-lg border border-pink-200 px-3 py-1 text-pink-700 hover:bg-pink-50">Abrir</a></td>
            </tr>
        @empty
            <tr><td colspan="7" class="px-4 py-8 text-center text-stone-500">No hay pedidos aquí.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
<div class="mt-4">{{ $pedidos->links() }}</div>
</x-refrescable>
@endsection
