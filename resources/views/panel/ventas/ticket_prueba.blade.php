<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Ticket de prueba</title>
    @include('panel._ticket_estilos')
</head>
<body>
    @php $config = fn ($k, $d = null) => \App\Models\ConfiguracionSitio::valor($k, $d); $mm = (int) ($config('ancho_ticket') ?: 80); @endphp
    <div class="barra">
        Esta es una <b>página de prueba</b>. Elige tu impresora de tickets en la ventana de impresión,
        con escala <b>100%</b> y márgenes <b>Ninguno</b>.
        <button onclick="window.print()">🖨 Imprimir prueba</button>
    </div>
    <h1>{{ $config('nombre_tienda', config('app.name')) }}</h1>
    <div class="c b">TICKET DE PRUEBA</div>
    <div class="c">Papel de {{ $mm }} mm · {{ now()->format('d/m/Y H:i') }}</div>
    <hr>
    <div>Si ves este texto completo, sin cortes a la derecha, el ancho es correcto:</div>
    <div style="word-break: break-all">1234567890123456789012345678901234567890</div>
    <div>|&lt;---- {{ $mm <= 58 ? 41 : 70 }} mm ----&gt;| (área imprimible)</div>
    <hr>
    <table>
        <tr><td>2 x Producto de prueba</td><td class="r">$10.00</td></tr>
        <tr class="b"><td>TOTAL</td><td class="r">$10.00</td></tr>
    </table>
    <hr>
    <div class="c">Si se imprimió, tu impresora está lista. ✔</div>
    <script>
        // Imprime solo al abrirse; si el navegador bloquea la ventana, usa el botón de arriba.
        window.addEventListener('load', () => setTimeout(() => window.print(), 300));
    </script>
</body>
</html>
