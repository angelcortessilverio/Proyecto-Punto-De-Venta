@extends('layouts.tienda')
@section('titulo', $categoria?->nombre ?? 'Inicio')

@section('contenido')
@if ($banners->isNotEmpty())
    <div x-data="{ i: 0, n: {{ $banners->count() }}, ver: null, pausa: false }"
         x-init="n > 1 && setInterval(() => { if (!ver && !pausa) i = (i + 1) % n }, 5000)"
         @keydown.escape.window="ver = null"
         class="relative mb-6">
        <div class="relative overflow-hidden rounded-2xl" @mouseenter="pausa = true" @mouseleave="pausa = false">
            @foreach ($banners as $k => $b)
                @php $conProducto = $b->producto && $b->producto->articulos->isNotEmpty(); @endphp
                <button type="button" x-show="i === {{ $k }}" @click="{{ $conProducto ? 'ver = '.$b->id : '' }}"
                        class="block w-full {{ $conProducto ? 'cursor-pointer' : 'cursor-default' }}" aria-label="{{ $b->titulo ?: 'Banner' }}">
                    <img src="{{ asset('uploads/'.$b->imagen) }}" alt="{{ $b->titulo }}" class="aspect-[3/1] w-full object-cover">
                    @if ($conProducto)
                        <span class="absolute bottom-3 right-3 rounded-full bg-white/90 px-3 py-1 text-sm font-medium text-stone-800 shadow">🛒 Pedir {{ $b->producto->nombre }}</span>
                    @endif
                </button>
            @endforeach
            @if ($banners->count() > 1)
                <div class="absolute inset-x-0 bottom-3 flex justify-center gap-1.5">
                    @foreach ($banners as $k => $b)
                        <button type="button" @click="i = {{ $k }}" class="h-2 w-2 rounded-full" :class="i === {{ $k }} ? 'bg-white' : 'bg-white/50'" aria-label="Banner {{ $k + 1 }}"></button>
                    @endforeach
                </div>
            @endif
        </div>

        {{-- Ventana emergente con el producto del banner --}}
        @foreach ($banners as $b)
            @if ($b->producto && $b->producto->articulos->isNotEmpty())
                <div x-show="ver === {{ $b->id }}" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4" @click.self="ver = null">
                    <div class="relative w-full max-w-xs">
                        <button type="button" @click="ver = null" class="absolute -right-2 -top-2 z-10 h-8 w-8 rounded-full bg-white text-xl leading-none shadow" aria-label="Cerrar">×</button>
                        @include('tienda._tarjeta', ['p' => $b->producto])
                    </div>
                </div>
            @endif
        @endforeach
    </div>
@endif

<form class="mb-4 md:hidden"><input name="q" value="{{ $q }}" placeholder="Buscar dulces…"></form>

@foreach ($secciones as $s)
    <section class="mb-8 rounded-2xl bg-gradient-to-br from-pink-50 to-amber-50 p-4">
        <div class="mb-3 flex flex-wrap items-baseline justify-between gap-2">
            <h2 class="text-2xl font-bold">{{ $s['t']->titulo }}</h2>
            <div class="flex gap-3 text-sm">
                <a href="{{ route('tienda.especiales.nuevo') }}" class="font-medium text-[var(--primario)] underline">🎁 Haz un pedido especial</a>
                <a href="{{ route('tienda.inicio', ['temporada' => $s['t']->slug]) }}" class="text-[var(--primario)] underline">Ver todo</a>
            </div>
        </div>
        @if ($s['t']->descripcion)<p class="mb-3 text-sm text-stone-600">{{ $s['t']->descripcion }}</p>@endif
        <div class="grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-4">
            @foreach ($s['productos'] as $p)
                @include('tienda._tarjeta', ['p' => $p])
            @endforeach
        </div>
    </section>
@endforeach

@if ($ofertas->isNotEmpty())
    <section class="mb-8">
        <div class="mb-3 flex items-baseline justify-between">
            <h2 class="text-2xl font-bold">🔥 Ofertas</h2>
            <a href="{{ route('tienda.inicio', ['ofertas' => 1]) }}" class="text-sm text-[var(--primario)] underline">Ver todas</a>
        </div>
        <div class="grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-4">
            @foreach ($ofertas as $p)
                @include('tienda._tarjeta', ['p' => $p])
            @endforeach
        </div>
    </section>
@endif

<h1 class="mb-4 text-2xl font-bold">
    {{ $q !== '' ? "Resultados para “{$q}”" : ($soloOfertas ? '🔥 Ofertas' : ($temporada?->titulo ?? trim(($categoria?->nombre ?? '').($marca ? ' '.$marca->nombre : '')) ?: 'Todos nuestros productos')) }}
</h1>
@if ($marcasCategoria->isNotEmpty())
    <div class="-mt-2 mb-4 flex flex-wrap gap-2 text-sm">
        <span class="py-1 text-stone-500">Marcas:</span>
        <a href="{{ route('tienda.inicio', ['categoria' => $categoria->slug]) }}"
           class="rounded-full px-3 py-1 {{ ! $marca ? 'bg-[var(--primario)] text-white' : 'bg-white shadow-sm hover:bg-stone-50' }}">Todas</a>
        @foreach ($marcasCategoria as $m)
            <a href="{{ route('tienda.inicio', ['categoria' => $categoria->slug, 'marca' => $m->slug]) }}"
               class="rounded-full px-3 py-1 {{ $marca?->id === $m->id ? 'bg-[var(--primario)] text-white' : 'bg-white shadow-sm hover:bg-stone-50' }}">{{ $m->nombre }}</a>
        @endforeach
    </div>
@endif

@if ($productos->isEmpty())
    <p class="rounded-xl bg-white p-6 text-stone-500 shadow-sm">No encontramos productos{{ $q !== '' ? ' con esa búsqueda' : ' en esta categoría' }}.</p>
@else
<div class="grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-4">
    @foreach ($productos as $p)
        @include('tienda._tarjeta', ['p' => $p])
    @endforeach
</div>
<div class="mt-6">{{ $productos->links() }}</div>
@endif
@endsection
