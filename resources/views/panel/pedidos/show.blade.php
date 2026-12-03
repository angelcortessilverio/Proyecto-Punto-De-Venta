@extends('layouts.panel')
@section('titulo', 'Pedido '.$pedido->folio)

@php
    $activo = in_array($pedido->estado, ['pendiente', 'surtiendo', 'listo']);
    $surtible = in_array($pedido->estado, ['pendiente', 'surtiendo', 'listo']);
    $totalSurtido = $pedido->detalles->sum(fn ($d) => (float) $d->cantidad_surtida * (float) $d->precio_unitario);
@endphp

@section('contenido')
<a href="{{ route('panel.pedidos.index') }}" class="text-sm text-pink-700 hover:underline">← Pedidos</a>

@if (session('ticket'))
    <div class="mt-3 flex flex-wrap gap-2"><a href="{{ session('ticket') }}?ver=1" target="_blank" class="rounded-lg border border-stone-300 bg-white px-4 py-2 text-sm">👁 Ver ticket</a><a href="{{ session('ticket') }}" target="_blank" class="rounded-lg bg-stone-800 px-4 py-2 text-sm text-white">🖨 Imprimir ticket</a></div>
@endif

<div class="mt-3 grid gap-6 lg:grid-cols-3"
     x-data="surtido(@js($pedido->detalles->mapWithKeys(fn ($d) => [$d->id => (float) $d->cantidad_surtida])), @js(route('panel.pedidos.surtir', $pedido)))">
    <div class="space-y-4 lg:col-span-2">
        <div class="rounded-xl bg-white p-5 shadow-sm">
            @if ($pedido->aviso_existencias)
                <div class="mb-3 rounded-lg border border-red-300 bg-red-50 p-3 text-sm text-red-800">⚠ {{ $pedido->aviso_existencias }}. Surte lo que haya, ofrece un cambio al cliente o cancela el pedido.</div>
            @endif
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 class="text-xl font-semibold">{{ $pedido->folio }} <x-estado-pedido :estado="$pedido->estado" class="ml-1 align-middle" /></h2>
                    <p class="text-sm text-stone-500">{{ $pedido->cliente->nombre }} · {{ $pedido->cliente->telefono }} · {{ $pedido->cliente->correo }}</p>
                    <p class="text-sm text-stone-500">Pedido el {{ $pedido->creado_en->format('d/m/Y H:i') }}
                        @if ($activo) · <span class="font-medium text-amber-700">vence {{ $pedido->vence_en->format('d/m/Y H:i') }} ({{ $pedido->vence_en->diffForHumans() }})</span>@endif
                        @if ($pedido->reactivaciones) · reactivado {{ $pedido->reactivaciones }} vez/veces @endif
                    </p>
                </div>
            </div>
            @if ($pedido->notas)<p class="mt-3 rounded-lg bg-amber-50 p-3 text-sm">📝 {{ $pedido->notas }}</p>@endif

            @if ($surtible)
                <div class="mt-4">
                    <input x-ref="codigo" x-model="codigo" @keydown.enter.prevent="escanear()" x-init="$el.focus()" autocomplete="off"
                           class="w-full rounded-lg border-2 border-pink-400 px-4 py-2 font-mono text-xl" placeholder="Escanea cada producto para surtir…">
                    <p x-show="msg" x-text="msg" class="mt-1 text-sm" :class="err ? 'text-red-600' : 'text-green-700'"></p>
                </div>
            @endif

            <table class="mt-4 w-full text-sm">
                <thead class="text-left text-stone-500">
                    <tr class="[&>th]:px-2 [&>th]:py-1"><th>Producto</th><th>Código</th><th class="text-center">Pedido</th><th class="text-center">Surtido</th><th class="text-right">Precio</th><th class="text-right">Importe</th></tr>
                </thead>
                <tbody class="divide-y divide-stone-100">
                @foreach ($pedido->detalles as $d)
                    <tr class="[&>td]:px-2 [&>td]:py-2" :class="surtidas[{{ $d->id }}] >= {{ +$d->cantidad }} ? 'bg-green-50' : ''">
                        <td>
                            <div class="flex items-center gap-3">
                                <x-foto-producto :producto="$d->articulo->producto" tam="h-12 w-12" />
                                <div><b>{{ $d->articulo->producto->nombre }}</b><div class="text-xs text-stone-500">{{ $d->articulo->unidadMedida->nombre }}{{ $d->articulo->contenidoTexto() ? " · contiene ".$d->articulo->contenidoTexto() : "" }}</div></div>
                            </div>
                        </td>
                        <td class="font-mono text-xs">{{ $d->articulo->codigo_barras }}</td>
                        <td class="text-center">{{ +$d->cantidad }}</td>
                        <td class="text-center">
                            @if ($surtible)
                                <div class="inline-flex items-center gap-1">
                                    <button type="button" class="h-7 w-7 rounded border" @click="ajustar(@js($d->articulo->codigo_barras), -1)">−</button>
                                    <span class="w-8 font-semibold" x-text="surtidas[{{ $d->id }}]"></span>
                                    <button type="button" class="h-7 w-7 rounded border" @click="ajustar(@js($d->articulo->codigo_barras), 1)">+</button>
                                </div>
                            @else
                                {{ +$d->cantidad_surtida }}
                            @endif
                        </td>
                        <td class="text-right">${{ number_format($d->precio_unitario, 2) }}</td>
                        <td class="text-right">${{ number_format($d->subtotal, 2) }}</td>
                    </tr>
                @endforeach
                </tbody>
                <tfoot>
                    <tr><td colspan="5" class="px-2 pt-3 text-right">Total del pedido</td><td class="px-2 pt-3 text-right font-semibold">${{ number_format($pedido->total, 2) }}</td></tr>
                </tfoot>
            </table>
        </div>

        {{-- Acciones --}}
        <div class="flex flex-wrap items-start gap-3">
            @if (in_array($pedido->estado, ['pendiente', 'surtiendo']))
                <form method="POST" action="{{ route('panel.pedidos.listo', $pedido) }}"
                      @submit="if (incompleto() && !confirm('Hay productos sin surtir completos. Se cobrará solo lo surtido. ¿Marcar listo?')) $event.preventDefault()">
                    @csrf <button class="rounded-lg bg-green-600 px-5 py-2.5 font-medium text-white hover:bg-green-700">✓ Marcar listo para recoger</button>
                </form>
            @endif

            @if ($pedido->estado === 'listo')
                @if (! $cajaAbierta)
                    <div class="rounded-lg bg-amber-50 p-3 text-sm text-amber-900">Para cobrar, primero <a href="{{ route('panel.caja') }}" class="underline">abre la caja</a>.</div>
                @else
                <form method="POST" action="{{ route('panel.pedidos.cobrar', $pedido) }}" class="flex flex-wrap items-end gap-3 rounded-xl bg-white p-4 shadow-sm"
                      x-data="{ metodo: 'efectivo', recibido: {{ round($totalSurtido, 2) }} }" onsubmit="return confirm('¿Entregar y cobrar el pedido?')">
                    @csrf
                    <div>
                        <div class="text-xs text-stone-500">A cobrar (lo surtido)</div>
                        <div class="text-2xl font-bold">${{ number_format($totalSurtido, 2) }}</div>
                    </div>
                    <label class="text-sm">Forma de pago
                        <select name="metodo_pago" x-model="metodo" class="!w-40">
                            <option value="efectivo">Efectivo</option><option value="tarjeta">Tarjeta</option><option value="transferencia">Transferencia</option>
                        </select>
                    </label>
                    <label class="text-sm" x-show="metodo === 'efectivo'">Recibido
                        <input type="number" name="recibido" step="0.01" min="0" x-model.number="recibido" class="!w-32">
                    </label>
                    <div x-show="metodo === 'efectivo'" class="pb-2 text-sm">Cambio: <b x-text="'$' + Math.max(0, recibido - {{ round($totalSurtido, 2) }}).toFixed(2)"></b></div>
                    <button class="rounded-lg bg-pink-600 px-5 py-2.5 font-medium text-white hover:bg-pink-700">Entregar y cobrar</button>
                </form>
                @endif
            @endif

            @if ($activo)
                <form method="POST" action="{{ route('panel.pedidos.cancelar', $pedido) }}" class="ml-auto"
                      onsubmit="const m = prompt('¿Cancelar el pedido? Escribe el motivo:'); if (m === null) return false; this.motivo.value = m;">
                    @csrf <input type="hidden" name="motivo">
                    <button class="rounded-lg border border-red-300 px-4 py-2.5 text-red-700 hover:bg-red-50">Cancelar pedido</button>
                </form>
            @endif

            @if ($pedido->venta)
                <a href="{{ route('panel.ventas.ticket', [$pedido->venta, 'ver' => 1]) }}" target="_blank" class="rounded-lg border px-4 py-2.5">👁 Ver ticket {{ $pedido->venta->folio }}</a>
                <a href="{{ route('panel.ventas.ticket', $pedido->venta) }}" target="_blank" class="rounded-lg border px-4 py-2.5">🖨 Imprimir</a>
            @endif
        </div>
    </div>

    <div class="h-fit rounded-xl bg-white p-5 shadow-sm">
        <h2 class="font-semibold">Historial</h2>
        <ol class="mt-3 space-y-3 border-l-2 border-stone-200 pl-4 text-sm">
            @foreach ($pedido->historial as $h)
                <li>
                    <x-estado-pedido :estado="$h->estado" />
                    <div class="text-xs text-stone-500">{{ $h->fecha->format('d/m/Y H:i') }} · {{ $h->usuario?->nombre ?? 'Cliente / sistema' }}</div>
                    @if ($h->nota)<div class="text-stone-600">{{ $h->nota }}</div>@endif
                </li>
            @endforeach
        </ol>
    </div>
</div>

<script>
function surtido(surtidas, url) {
    const token = document.querySelector('meta[name=csrf-token]').content;
    const pedido = @js($pedido->detalles->mapWithKeys(fn ($d) => [$d->id => (float) $d->cantidad]));
    return {
        surtidas, codigo: '', msg: '', err: false, cola: Promise.resolve(),
        incompleto() { return Object.keys(pedido).some(id => this.surtidas[id] < pedido[id]); },
        escanear() {
            const c = this.codigo.trim(); this.codigo = '';
            if (c) this.ajustar(c, 1);
        },
        ajustar(codigo, delta) {
            this.cola = this.cola.then(async () => {
                const r = await fetch(url, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token },
                    body: JSON.stringify({ codigo, delta }),
                });
                const d = await r.json();
                this.err = !r.ok; this.msg = d.message;
                if (r.ok) this.surtidas[d.detalle_id] = d.surtida;
                this.$refs.codigo?.focus();
            }).catch(() => { this.err = true; this.msg = 'Error de conexión.'; });
        },
    };
}
</script>
@endsection
