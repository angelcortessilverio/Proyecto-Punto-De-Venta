<?php

namespace App\Support;

use App\Models\Articulo;
use Picqer\Barcode\BarcodeGeneratorSVG;

class CodigoBarras
{
    /** SVG del código: EAN-13 si es un EAN válido, si no Code 128 (acepta letras y números). */
    public static function svg(string $codigo, float $ancho = 1.6, float $alto = 40): string
    {
        $tipo = self::esEan13($codigo) ? BarcodeGeneratorSVG::TYPE_EAN_13 : BarcodeGeneratorSVG::TYPE_CODE_128;

        return (new BarcodeGeneratorSVG)->getBarcode($codigo, $tipo, $ancho, $alto);
    }

    public static function esEan13(string $codigo): bool
    {
        return (bool) preg_match('/^\d{13}$/', $codigo) && self::digitoVerificador(substr($codigo, 0, 12)) === (int) $codigo[12];
    }

    /**
     * Código interno para dulces sin código de fábrica (granel, bolsitas armadas en tienda).
     * EAN-13 con prefijo 20 (reservado para uso interno de la tienda), único en el catálogo.
     */
    public static function generarInterno(): string
    {
        do {
            $base = '20'.str_pad((string) random_int(0, 9_999_999_999), 10, '0', STR_PAD_LEFT);
            $codigo = $base.self::digitoVerificador($base);
        } while (Articulo::where('codigo_barras', $codigo)->exists());

        return $codigo;
    }

    private static function digitoVerificador(string $doce): int
    {
        $suma = 0;
        foreach (str_split($doce) as $i => $d) {
            $suma += (int) $d * ($i % 2 ? 3 : 1);
        }

        return (10 - $suma % 10) % 10;
    }
}
