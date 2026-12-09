<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Ticket {{ $venta->folio }}</title>
    @include('panel._ticket_estilos', ['cerrar' => ! request()->boolean('ver')])
    <style>
        .tot { font-size: 15px; font-weight: bold; }
        .cancelada { font-size: 18px; font-weight: bold; text-align: center; border: 2px solid #000; padding: 4px; }
    </style>
</head>
<body @unless (request()->boolean('ver')) onload="window.print()" @endunless>
    @if (request()->boolean('ver'))
        <div class="barra">Vista previa del ticket<br><button onclick="window.print()">🖨 Imprimir</button> <button onclick="window.close()">Cerrar</button></div>
    @endif
    @php $config = fn ($k, $d = null) => \App\Models\ConfiguracionSitio::valor($k, $d); @endphp
    <h1>{{ $config('nombre_tienda', config('app.name')) }}</h1>
    @if ($config('direccion'))<div class="c">{{ $config('direccion') }}</div>@endif
    @if ($config('telefono'))<div class="c">Tel. {{ $config('telefono') }}</div>@endif
    <hr>
    <div>Folio: {{ $venta->folio }}</div>
    <div>Fecha: {{ $venta->fecha->format('d/m/Y H:i') }}</div>
    <div>Atendió: {{ $venta->usuario->nombre }}</div>
    @if ($venta->estado === 'cancelada')<div class="cancelada">CANCELADA</div>@endif
    <hr>
    <table>
        @foreach ($venta->detalles as $d)
            <tr><td colspan="2">{{ $d->articulo->producto->nombre }} ({{ $d->articulo->unidadMedida->abreviatura }})</td></tr>
            <tr><td>{{ +$d->cantidad }} x ${{ number_format($d->precio_unitario, 2) }}@if ((float) $d->subtotal < round((float) $d->cantidad * $d->articulo->precioPara((float) $d->cantidad), 2) - 0.005) <i>(oferta)</i>@endif</td><td class="r">${{ number_format($d->subtotal, 2) }}</td></tr>
        @endforeach
    </table>
    <hr>
    <table>
        <tr class="tot"><td>TOTAL</td><td class="r">${{ number_format($venta->total, 2) }}</td></tr>
        <tr><td style="text-transform: capitalize">{{ $venta->metodo_pago }}</td><td class="r">${{ number_format($venta->recibido, 2) }}</td></tr>
        @if ($venta->metodo_pago === 'efectivo')
            <tr><td>Cambio</td><td class="r">${{ number_format($venta->cambio, 2) }}</td></tr>
        @endif
    </table>
    <hr>
    <div class="c">¡Gracias por su compra!</div>
    <p class="c"><button onclick="window.print()">Imprimir</button></p>
</body>
</html>
