<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Corte de caja #{{ $corte->id }}</title>
    @include('panel._ticket_estilos', ['cerrar' => ! request()->boolean('ver')])
    <style>
        .grande { font-size: 14px; font-weight: bold; }
        .caja { border: 2px solid #000; padding: 4px; text-align: center; font-weight: bold; margin: 6px 0; }
        .firma { margin-top: 18px; border-top: 1px solid #000; text-align: center; font-size: 10px; padding-top: 2px; }
    </style>
</head>
<body @unless (request()->boolean('ver')) onload="window.print()" @endunless>
    @if (request()->boolean('ver'))
        <div class="barra">Vista previa del ticket<br><button onclick="window.print()">🖨 Imprimir</button> <button onclick="window.close()">Cerrar</button></div>
    @endif
    @php
        $config = fn ($k, $d = null) => \App\Models\ConfiguracionSitio::valor($k, $d);
        $m = fn ($n) => '$'.number_format((float) $n, 2);
        $cerrado = $corte->estado === 'cerrado';
        $dif = (float) $corte->diferencia;
    @endphp
    <h1>{{ $config('nombre_tienda', config('app.name')) }}</h1>
    @if ($config('direccion'))<div class="c">{{ $config('direccion') }}</div>@endif
    <hr>
    <div class="caja">CORTE DE CAJA #{{ $corte->id }}{{ $cerrado ? '' : ' (PARCIAL)' }}</div>
    <div>Abrió: {{ $corte->abiertoPor->nombre }}</div>
    <div>Apertura: {{ $corte->abierto_en->format('d/m/Y H:i') }}</div>
    @if ($cerrado)
        <div>Cerró: {{ $corte->cerradoPor?->nombre }}</div>
        <div>Cierre: {{ $corte->cerrado_en->format('d/m/Y H:i') }}</div>
        <div>Autorizó: {{ $corte->autorizadoPor?->nombre }}</div>
    @else
        <div>Impreso: {{ now()->format('d/m/Y H:i') }}</div>
    @endif
    <hr>
    <table>
        <tr><td>Fondo inicial</td><td class="r">{{ $m($corte->fondo_inicial) }}</td></tr>
        @foreach (['efectivo' => 'Efectivo', 'tarjeta' => 'Tarjeta', 'transferencia' => 'Transf.'] as $k => $t)
            <tr><td>{{ $t }} ({{ $resumen['por_metodo'][$k]->ventas ?? 0 }})</td><td class="r">{{ $m($resumen['por_metodo'][$k]->total ?? 0) }}</td></tr>
        @endforeach
        <tr class="b"><td>Ventas ({{ $resumen['ventas'] }})</td><td class="r">{{ $m($resumen['total']) }}</td></tr>
        @if ($resumen['especiales_total'] != 0)
            <tr><td>Pedidos esp.</td><td class="r">{{ $m($resumen['especiales_total']) }}</td></tr>
        @endif
        @if ($resumen['canceladas'])
            <tr><td>Cancel. (no suman)</td><td class="r">{{ $resumen['canceladas'] }}</td></tr>
        @endif
    </table>
    <hr>
    <table>
        <tr><td>Efectivo esperado</td><td class="r">{{ $m($cerrado ? $corte->efectivo_esperado : $resumen['efectivo_esperado']) }}</td></tr>
        @if ($cerrado)
            <tr><td>Efectivo contado</td><td class="r">{{ $m($corte->efectivo_contado) }}</td></tr>
            <tr class="grande"><td>{{ $dif == 0 ? 'CUADRA' : ($dif < 0 ? 'FALTANTE' : 'SOBRANTE') }}</td><td class="r">{{ $m(abs($dif)) }}</td></tr>
        @endif
    </table>
    @if ($corte->notas)<hr><div>Notas: {{ $corte->notas }}</div>@endif
    @if ($corte->notas_autorizacion)<div>Encargado: {{ $corte->notas_autorizacion }}</div>@endif
    @if ($cerrado)
        <div class="firma">{{ $corte->cerradoPor?->nombre }}<br>Cajero</div>
        <div class="firma">{{ $corte->autorizadoPor?->nombre }}<br>Autorizó</div>
    @endif
    <hr>
    <div class="c">{{ now()->format('d/m/Y H:i') }}</div>
    <p class="c"><button onclick="window.print()">Imprimir</button></p>
</body>
</html>
