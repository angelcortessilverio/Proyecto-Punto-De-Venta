@extends('layouts.tienda')
@section('titulo', 'Pedido '.$pedido->folio)

@section('contenido')
<a href="{{ route('tienda.pedidos') }}" class="text-sm text-[var(--primario)] underline">← Mis pedidos</a>

<div class="mt-3 grid gap-6 lg:grid-cols-3">
    <div class="space-y-4 lg:col-span-2">
        <div class="rounded-xl bg-white p-5 shadow-sm">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h1 class="text-2xl font-bold">Pedido {{ $pedido->folio }}</h1>
                <x-estado-pedido :estado="$pedido->estado" class="text-sm" />
            </div>
            @if (in_array($pedido->estado, ['pendiente', 'surtiendo', 'listo']))
                <p class="mt-2 rounded-lg bg-amber-50 p-3 text-sm text-amber-900">
                    Tus dulces están apartados hasta el <b>{{ $pedido->vence_en->format('d/m/Y \a \l\a\s H:i') }}</b>.
                    Pasa a la tienda, di tu folio <b>{{ $pedido->folio }}</b> y paga al recoger.
                </p>
            @elseif ($pedido->estado === 'vencido')
                <p class="mt-2 rounded-lg bg-red-50 p-3 text-sm text-red-800">Este pedido venció porque pasaron 24 horas. Puedes reactivarlo si todavía hay existencias.</p>
            @endif

            <table class="mt-4 w-full text-sm">
                <thead class="text-left text-stone-500"><tr class="[&>th]:py-1"><th>Producto</th><th class="text-right">Cantidad</th><th class="text-right">Precio</th><th class="text-right">Importe</th></tr></thead>
                <tbody class="divide-y divide-stone-100">
                @foreach ($pedido->detalles as $d)
                    <tr class="[&>td]:py-2">
                        <td>
                            <div class="flex items-center gap-3">
                                <x-foto-producto :producto="$d->articulo->producto" tam="h-14 w-14" />
                                <div><div class="font-medium">{{ $d->articulo->producto->nombre }}</div><div class="text-xs text-stone-500">{{ $d->articulo->unidadMedida->nombre }}{{ $d->articulo->contenidoTexto() ? " · contiene ".$d->articulo->contenidoTexto() : "" }}</div></div>
                            </div>
                        </td>
                        <td class="text-right">{{ +$d->cantidad }}</td>
                        <td class="text-right">${{ number_format($d->precio_unitario, 2) }}</td>
                        <td class="text-right">${{ number_format($d->subtotal, 2) }}</td>
                    </tr>
                @endforeach
                </tbody>
                <tfoot><tr><td colspan="3" class="pt-3 text-right font-medium">Total</td><td class="pt-3 text-right text-lg font-bold">${{ number_format($pedido->total, 2) }}</td></tr></tfoot>
            </table>
            @if ($pedido->notas)<p class="mt-3 text-sm text-stone-500">Notas: {{ $pedido->notas }}</p>@endif
        </div>

        <div class="flex flex-wrap gap-2" x-data>
            <button type="button" @click="$dispatch('abrir-chat', @js('Hola, tengo una duda sobre mi pedido '.$pedido->folio.': '))"
                    class="rounded-lg border border-stone-300 bg-white px-5 py-2.5 hover:bg-stone-50">💬 Preguntar por este pedido</button>
            @if ($pedido->estado === 'vencido')
                <form method="POST" action="{{ route('tienda.pedidos.reactivar', $pedido) }}">
                    @csrf <button class="rounded-lg bg-[var(--primario)] px-5 py-2.5 font-medium text-white">Reactivar pedido</button>
                </form>
            @endif
            @if ($pedido->estado === 'pendiente')
                <form method="POST" action="{{ route('tienda.pedidos.cancelar', $pedido) }}" onsubmit="return confirm('¿Cancelar tu pedido?')">
                    @csrf <button class="rounded-lg border border-red-300 px-5 py-2.5 text-red-700 hover:bg-red-50">Cancelar pedido</button>
                </form>
            @endif
        </div>
    </div>

    <div class="h-fit rounded-xl bg-white p-5 shadow-sm">
        <h2 class="font-semibold">Seguimiento</h2>
        <ol class="mt-3 space-y-3 border-l-2 border-stone-200 pl-4 text-sm">
            @foreach ($pedido->historial as $h)
                <li>
                    <x-estado-pedido :estado="$h->estado" />
                    <div class="text-xs text-stone-500">{{ $h->fecha->format('d/m/Y H:i') }}</div>
                    @if ($h->nota)<div class="text-stone-600">{{ $h->nota }}</div>@endif
                </li>
            @endforeach
        </ol>
    </div>
</div>
@endsection
