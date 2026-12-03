@extends('layouts.tienda')
@section('titulo', 'Mis pedidos')

@section('contenido')
<h1 class="mb-4 text-2xl font-bold">Mis pedidos</h1>

@if ($especiales->isNotEmpty())
    <h2 class="mb-2 font-semibold">🎁 Pedidos especiales</h2>
    <div class="mb-6 space-y-3">
        @foreach ($especiales as $e)
            <a href="{{ route('tienda.especiales.show', $e) }}" class="flex items-center gap-4 rounded-xl bg-white p-4 shadow-sm hover:shadow {{ $e->estado === 'cotizado' ? 'ring-2 ring-[var(--primario)]' : '' }}">
                @if ($e->modelo?->imagen)
                    <img src="{{ asset('uploads/'.$e->modelo->imagen) }}" class="h-14 w-14 rounded-lg object-cover" alt="">
                @else
                    <div class="flex h-14 w-14 items-center justify-center rounded-lg bg-stone-100 text-2xl">🎁</div>
                @endif
                <div class="min-w-0 flex-1">
                    <div class="font-semibold">{{ $e->folio }} <x-estado-especial :p="$e" class="ml-1" /></div>
                    <div class="truncate text-sm text-stone-600">{{ $e->cantidad }} × {{ $e->descripcion }}</div>
                    <div class="text-xs text-stone-500">Para el {{ $e->fecha_entrega->translatedFormat('d \d\e F, H:i') }}</div>
                    @if ($e->estado === 'cotizado')<div class="text-xs font-medium text-[var(--primario)]">Tienes una cotización por revisar →</div>@endif
                </div>
                <div class="text-right font-bold">{{ $e->precio_total ? '$'.number_format($e->precio_total, 2) : '' }}</div>
            </a>
        @endforeach
    </div>
    <h2 class="mb-2 font-semibold">🛒 Pedidos de la tienda</h2>
@endif

<div class="space-y-3">
@forelse ($pedidos as $p)
    <a href="{{ route('tienda.pedidos.show', $p) }}" class="block rounded-xl bg-white p-4 shadow-sm hover:shadow">
        <div class="flex items-start justify-between gap-4">
            <div>
                <div class="font-semibold">{{ $p->folio }} <x-estado-pedido :estado="$p->estado" class="ml-1" /></div>
                <div class="text-sm text-stone-500">{{ $p->creado_en->format('d/m/Y H:i') }} · {{ $p->detalles_count }} producto(s)</div>
                @if (in_array($p->estado, ['pendiente', 'surtiendo', 'listo']))
                    <div class="text-xs text-amber-700">Recógelo antes del {{ $p->vence_en->format('d/m/Y H:i') }}</div>
                @endif
            </div>
            <div class="text-lg font-bold">${{ number_format($p->total, 2) }}</div>
        </div>

        <div class="mt-3 flex flex-wrap gap-3">
            @foreach ($p->detalles->take(6) as $d)
                <div class="flex items-center gap-2 rounded-lg bg-stone-50 py-1 pl-1 pr-3">
                    <x-foto-producto :producto="$d->articulo->producto" tam="h-12 w-12" />
                    <div class="text-sm leading-tight">
                        <div class="font-medium">{{ $d->articulo->producto->nombre }}</div>
                        <div class="text-xs text-stone-500">{{ +$d->cantidad }} × {{ $d->articulo->unidadMedida->nombre }}</div>
                    </div>
                </div>
            @endforeach
            @if ($p->detalles->count() > 6)
                <div class="flex items-center px-2 text-sm text-stone-500">y {{ $p->detalles->count() - 6 }} más…</div>
            @endif
        </div>
    </a>
@empty
    <div class="rounded-xl bg-white p-6 text-stone-500 shadow-sm">Aún no tienes pedidos. <a href="{{ route('tienda.inicio') }}" class="text-[var(--primario)] underline">Ver dulces</a></div>
@endforelse
</div>
<div class="mt-4">{{ $pedidos->links() }}</div>
@endsection
