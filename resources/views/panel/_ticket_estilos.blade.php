@php
    $ancho = (int) (\App\Models\ConfiguracionSitio::valor('ancho_ticket') ?: 58);
    // La cabeza de impresión no cubre todo el papel: en 58 mm imprime unos 48 mm y en 80 mm unos 72 mm.
    // Se usa un poco menos para que nada salga cortado, alineado a la izquierda del área imprimible.
    $imprimible = $ancho <= 58 ? 41 : 70;
    $izquierda = $ancho <= 58 ? 1.5 : 1;   // mm de holgura a la izquierda (la cabeza recorta el primer milímetro)
    $letra = $ancho <= 58 ? 10.5 : 12;
@endphp
<style>
    /* Papel continuo de impresora térmica: ancho fijo, alto automático y sin márgenes. */
    @page { size: {{ $ancho }}mm auto; margin: 0; }
    * { box-sizing: border-box; }
    html, body { margin: 0; background: #fff; }
    body { font-family: ui-monospace, Consolas, monospace; font-size: {{ $letra }}px; width: {{ $imprimible }}mm; margin: 0 0 0 {{ $izquierda }}mm; padding: 3mm 0 8mm; color: #000; }
    h1 { font-size: {{ $ancho <= 58 ? 15 : 16 }}px; text-align: center; margin: 0; }
    .c { text-align: center; } .r { text-align: right; } .b { font-weight: bold; }
    table { width: 100%; border-collapse: collapse; }
    td { vertical-align: top; padding: 1px 0; }
    hr { border: 0; border-top: 1px dashed #000; margin: 4px 0; }
    .barra { text-align: center; padding: 8px; background: #fde7f0; font-size: 14px; font-family: Arial, sans-serif; }
    @media print { button, .barra { display: none !important; } }
</style>
@if ($cerrar ?? false)
<script>
    // Al terminar de imprimir (o si se cancela) la ventana del ticket se cierra sola.
    window.addEventListener('afterprint', () => setTimeout(() => { try { window.close(); } catch (e) {} }, 300));
</script>
@endif
