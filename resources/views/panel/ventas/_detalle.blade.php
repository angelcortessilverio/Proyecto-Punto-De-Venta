{{-- Contenido de la ventana emergente con el detalle de una venta --}}
<div class="space-y-4">
    <div class="flex flex-wrap items-start justify-between gap-2">
        <div>
            <div class="text-xl font-semibold">Venta {{ $venta->folio }}
                @if ($venta->estado === 'cancelada')<span class="ml-1 rounded-full bg-red-100 px-2 py-0.5 text-xs text-red-700">Cancelada</span>@endif
            </div>
            <div class="text-sm text-stone-500">{{ $venta->fecha->format('d/m/Y H:i') }} · atendió {{ $venta->usuario->nombre }} · corte #{{ $venta->corte_id }}</div>
            <div class="text-sm text-stone-500">
                @if ($venta->pedido)
                    Pedido en línea <a href="{{ route('panel.pedidos.show', $venta->pedido) }}" class="text-pink-700 hover:underline">{{ $venta->pedido->folio }}</a>
                    de {{ $venta->pedido->cliente->nombre }} ({{ $venta->pedido->cliente->telefono }})
                @else
                    Venta de mostrador
                @endif
            </div>
        </div>
    </div>

    <table class="w-full text-sm">
        <thead class="text-left text-stone-500">
            <tr class="[&>th]:py-1"><th>Producto</th><th class="text-right">Cantidad</th><th class="text-right">Precio</th><th class="text-right">Importe</th></tr>
        </thead>
        <tbody class="divide-y divide-stone-100">
        @foreach ($venta->detalles as $d)
            <tr class="[&>td]:py-2">
                <td>
                    <div class="flex items-center gap-2">
                        <x-foto-producto :producto="$d->articulo->producto" tam="h-10 w-10" />
                        <div><div class="font-medium">{{ $d->articulo->producto->nombre }}</div><div class="text-xs text-stone-500">{{ $d->articulo->unidadMedida->nombre }} · <span class="font-mono">{{ $d->articulo->codigo_barras }}</span></div></div>
                    </div>
                </td>
                <td class="text-right">{{ +$d->cantidad }}</td>
                <td class="text-right">${{ number_format($d->precio_unitario, 2) }}</td>
                <td class="text-right font-medium">${{ number_format($d->subtotal, 2) }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>

    <dl class="ml-auto max-w-xs space-y-1 text-sm">
        <div class="flex justify-between text-base font-semibold"><dt>Total</dt><dd>${{ number_format($venta->total, 2) }}</dd></div>
        <div class="flex justify-between"><dt class="capitalize">{{ $venta->metodo_pago }}</dt><dd>${{ number_format($venta->recibido, 2) }}</dd></div>
        @if ($venta->metodo_pago === 'efectivo')
            <div class="flex justify-between"><dt>Cambio</dt><dd>${{ number_format($venta->cambio, 2) }}</dd></div>
        @endif
    </dl>

    <div class="flex justify-end gap-2 border-t pt-3">
        <a href="{{ route('panel.ventas.ticket', [$venta, 'ver' => 1]) }}" target="_blank" class="rounded-lg border px-4 py-2 text-sm hover:bg-stone-50">👁 Ver ticket</a>
        <a href="{{ route('panel.ventas.ticket', $venta) }}" target="_blank" class="rounded-lg border px-4 py-2 text-sm hover:bg-stone-50">🖨 Imprimir ticket</a>
    </div>
</div>
