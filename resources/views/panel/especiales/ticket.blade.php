<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Ticket {{ $pago->folio }}</title>
    @include('panel._ticket_estilos', ['cerrar' => ! request()->boolean('ver')])
    <style>
        .grande { font-size: 15px; font-weight: bold; }
        .caja { border: 2px solid #000; padding: 4px; text-align: center; font-weight: bold; margin: 6px 0; }
    </style>
</head>
<body @unless (request()->boolean('ver')) onload="window.print()" @endunless>
    @if (request()->boolean('ver'))
        <div class="barra">Vista previa del ticket<br><button onclick="window.print()">🖨 Imprimir</button> <button onclick="window.close()">Cerrar</button></div>
    @endif
    @php $config = fn ($k, $d = null) => \App\Models\ConfiguracionSitio::valor($k, $d); $m = fn ($n) => '$'.number_format((float) $n, 2); @endphp
    <h1>{{ $config('nombre_tienda', config('app.name')) }}</h1>
    @if ($config('direccion'))<div class="c">{{ $config('direccion') }}</div>@endif
    @if ($config('telefono'))<div class="c">Tel. {{ $config('telefono') }}</div>@endif
    <hr>
    <div class="caja">PEDIDO ESPECIAL · {{ mb_strtoupper(\App\Models\PagoEspecial::TIPOS[$pago->tipo]) }}</div>
    <div>Ticket: {{ $pago->folio }}</div>
    <div>Pedido: {{ $p->folio }}</div>
    <div>Fecha: {{ $pago->fecha->format('d/m/Y H:i') }}</div>
    <div>Atendió: {{ $pago->usuario->nombre }}</div>
    <div>Cliente: {{ $p->nombre_contacto }} {{ $p->telefono_contacto ? '· '.$p->telefono_contacto : '' }}</div>
    <hr>
    <div class="b">{{ $p->cantidad }} × {{ $p->descripcion }}</div>
    @if ($p->dedicatoria)<div>Dedicatoria: "{{ $p->dedicatoria }}"</div>@endif
    <div class="b">ENTREGA: {{ $p->fecha_entrega->translatedFormat('D d/m/Y H:i') }}</div>
    <hr>
    <table>
        <tr><td>Total del pedido</td><td class="r">{{ $m($p->precio_total) }}</td></tr>
        <tr class="grande"><td>{{ $pago->tipo === 'devolucion' ? 'DEVOLUCIÓN' : 'ESTE PAGO' }}</td><td class="r">{{ $m(abs($pago->monto)) }}</td></tr>
        @if ($pago->tipo !== 'devolucion')
            <tr><td style="text-transform: capitalize">{{ $pago->metodo_pago }}</td><td class="r">{{ $m($pago->recibido) }}</td></tr>
            @if ($pago->metodo_pago === 'efectivo')<tr><td>Cambio</td><td class="r">{{ $m($pago->cambio) }}</td></tr>@endif
        @endif
        <tr><td>Pagado a la fecha</td><td class="r">{{ $m($p->pagado) }}</td></tr>
        <tr class="b"><td>SALDO PENDIENTE</td><td class="r">{{ $m($p->saldo) }}</td></tr>
    </table>
    <hr>
    @if ($p->saldo > 0 && $pago->tipo !== 'devolucion')
        <div class="c">Presenta este ticket al recoger tu pedido y liquida el saldo.</div>
    @endif
    <div class="c">¡Gracias por su preferencia!</div>
    <p class="c"><button onclick="window.print()">Imprimir</button></p>
</body>
</html>
