{{-- Tarjeta de producto para pedir. Requiere $p con articulos (activos) y su unidadMedida. --}}
@php
    $inicial = $p->articulos->first(fn ($a) => $a->stock_disponible > 0) ?? $p->articulos->first();
    $promo = $p->articulos->map->promocionVigente->filter()->first();
@endphp
<div class="relative flex flex-col overflow-hidden rounded-xl bg-white shadow-sm {{ $clase ?? '' }}"
     x-data="{ art: {{ $inicial?->id ?? 'null' }}, cant: 1 }">
    @if ($promo)
        <span class="absolute left-2 top-2 z-10 rounded-full bg-red-600 px-2.5 py-1 text-xs font-bold text-white shadow">
            {{ $promo->etiqueta ?: ($promo->tipo === 'porcentaje' ? '-'.(+$promo->valor).'%' : '¡Oferta!') }}
        </span>
    @endif
    @if ($p->imagen)
        <button type="button" class="group relative block w-full cursor-zoom-in" title="Ver más grande"
                @click="$dispatch('ver-imagen', { src: @js(asset('uploads/'.$p->imagen)), titulo: @js($p->nombre) })">
            <img src="{{ asset('uploads/'.$p->imagen) }}" alt="{{ $p->nombre }}" class="aspect-square w-full bg-white object-contain transition group-hover:scale-105">
            <span class="absolute bottom-2 right-2 rounded-full bg-white/90 px-2 py-0.5 text-xs text-stone-700 opacity-0 shadow transition group-hover:opacity-100">🔍 Ampliar</span>
        </button>
    @else
        <div class="flex aspect-square w-full items-center justify-center bg-stone-100 text-6xl">🍬</div>
    @endif
    <div class="flex flex-1 flex-col gap-2 p-3">
        <div class="font-semibold leading-tight">{{ $p->nombre }}</div>
        @if ($p->marca)<div class="-mt-1 text-xs font-medium uppercase tracking-wide text-stone-400">{{ $p->marca->nombre }}</div>@endif
        @if ($p->descripcion)<div class="line-clamp-2 text-xs text-stone-500">{{ $p->descripcion }}</div>@endif

        <div class="mt-auto space-y-1">
            @foreach ($p->articulos as $a)
                @php $disp = max(0, $a->stock_disponible); @endphp
                <label class="flex cursor-pointer items-center justify-between gap-2 rounded-lg border px-2 py-1.5 text-sm"
                       :class="art === {{ $a->id }} ? 'border-[var(--primario)] bg-pink-50' : 'border-stone-200'">
                    <span class="flex items-center gap-2">
                        <input type="radio" class="sr-only" value="{{ $a->id }}" x-model.number="art" @disabled($disp <= 0)>
                        <span class="leading-tight">{{ $a->unidadMedida->nombre }}
                            @if ($a->contenidoTexto())
                                <span class="block text-xs text-stone-500">Contiene {{ $a->contenidoTexto() }}</span>
                                <span class="block text-[11px] text-stone-400">${{ number_format($a->precioPorContenido(), 2) }} c/u</span>
                            @endif
                        </span>
                    </span>
                    <span class="text-right">
                        @if ($a->promocionVigente)
                            <span class="text-xs text-stone-400 line-through">${{ number_format($a->precio, 2) }}</span>
                            <b class="text-red-600">${{ number_format($a->precioVigente(), 2) }}</b>
                        @else
                            <b>${{ number_format($a->precio, 2) }}</b>
                        @endif
                        <span class="block text-xs {{ $disp > 0 ? 'text-stone-500' : 'text-red-600' }}">{{ $disp > 0 ? 'Disponibles: '.+$disp : 'Agotado' }}</span>
                    </span>
                </label>
                @if ($a->promocionVigente?->termina)
                    <div class="px-2 text-xs text-red-600">Oferta hasta el {{ $a->promocionVigente->termina->format('d/m') }}</div>
                @endif
                @foreach ($a->ofertasPaquete() as $o)
                    <div class="flex justify-between rounded bg-red-50 px-2 py-0.5 text-xs font-medium text-red-700">
                        <span>Oferta: {{ +$o->cantidad_minima }} por</span><b>${{ number_format($o->precio, 2) }}</b>
                    </div>
                @endforeach
                @foreach ($a->escalonesMayoreo()->filter(fn ($m) => (float) $m->precio < $a->precioVigente()) as $m)
                    <div class="flex justify-between rounded bg-green-50 px-2 py-0.5 text-xs text-green-800">
                        <span>Mayoreo desde {{ +$m->cantidad_minima }}</span><b>${{ number_format($m->precio, 2) }} c/u</b>
                    </div>
                @endforeach
            @endforeach
        </div>

        @if ($p->articulos->contains(fn ($a) => $a->stock_disponible > 0))
            <form method="POST" action="{{ route('tienda.carrito.agregar') }}" class="flex gap-2">
                @csrf
                <input type="hidden" name="articulo_id" :value="art">
                <input type="number" name="cantidad" x-model.number="cant" min="1" step="1" class="!mt-0 !w-16 !px-2 text-center">
                <button class="flex-1 rounded-lg bg-[var(--primario)] py-2 text-sm font-medium text-white hover:opacity-90">Agregar</button>
            </form>
        @else
            <div class="rounded-lg bg-stone-100 py-2 text-center text-sm text-stone-500">Agotado</div>
        @endif
    </div>
</div>
