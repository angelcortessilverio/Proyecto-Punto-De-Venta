<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Etiquetas</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; font-family: Arial, Helvetica, sans-serif; color: #000; }
        .barra { text-align: center; padding: 8px; background: #fde7f0; font-size: 14px; }
        .etq { overflow: hidden; display: flex; flex-direction: column; align-items: center; justify-content: center; text-align: center; padding: 1.5mm 2mm; }
        .etq .nom { font-size: 8pt; font-weight: bold; line-height: 1.1; max-height: 2.2em; overflow: hidden; }
        .etq .um { font-weight: normal; }
        .etq .cod svg { width: 100%; height: 9mm; display: block; }
        .etq .num { font-size: 7pt; letter-spacing: 1px; }
        .etq .pre { font-size: 11pt; font-weight: bold; }

        /* Hoja carta: 3 columnas × 10 filas de 63 × 25 mm */
        .carta { width: 215.9mm; padding: 12.7mm 6mm 0; display: grid; grid-template-columns: repeat(3, 63mm); grid-auto-rows: 25.4mm; column-gap: 4mm; }
        .carta .etq { border: 1px dashed #ddd; }
        /* Térmica: una etiqueta de 50 × 25 mm por página */
        .termica .etq { width: 50mm; height: 25mm; page-break-after: always; }

        @media print {
            .barra { display: none; }
            .carta .etq { border: 0; }
            @page { margin: 0; size: {{ $formato === 'termica' ? '50mm 25mm' : 'letter' }}; }
        }
    </style>
</head>
<body onload="window.print()">
    <div class="barra">{{ $etiquetas->count() }} etiqueta(s). Si no se abrió la impresión: <button onclick="window.print()">Imprimir</button>
        · En la ventana de impresión usa escala 100% y márgenes "Ninguno".</div>
    <div class="{{ $formato }}">
        @foreach ($etiquetas as $e)
            <div class="etq">
                <div class="nom">{{ $e['a']->producto->nombre }} <span class="um">({{ $e['a']->unidadMedida->abreviatura }})</span></div>
                <div class="cod">{!! $e['svg'] !!}</div>
                <div class="num">{{ $e['a']->codigo_barras }}</div>
                @if ($conPrecio)<div class="pre">${{ number_format($e['a']->precio, 2) }}</div>@endif
            </div>
        @endforeach
    </div>
</body>
</html>
