<?php

namespace App\Support;

use App\Models\Sucursal;
use Illuminate\Support\Facades\DB;

/**
 * Folios por sucursal: SPB-V000123. Cada sucursal y tipo tiene su propio contador,
 * así dos sucursales (o la nube y una computadora local) nunca repiten folio.
 *
 * En la web se define FOLIO_PREFIJO=WEB para que sus folios (pedidos en línea y especiales) no choquen con los de la PC.
 *
 * Tipos: V venta, P pedido en línea, E pedido especial, A anticipo/pago de pedido especial.
 */
class Folios
{
    public static function generar(string $tipo, ?int $sucursalId = null): string
    {
        $sucursalId ??= Sucursal::actualId();

        return DB::transaction(function () use ($tipo, $sucursalId) {
            $sucursal = Sucursal::findOrFail($sucursalId);

            DB::table('contadores_folio')->insertOrIgnore(['sucursal_id' => $sucursal->id, 'tipo' => $tipo, 'ultimo' => 0]);
            $fila = DB::table('contadores_folio')->where('sucursal_id', $sucursal->id)->where('tipo', $tipo)->lockForUpdate()->first();
            $siguiente = (int) $fila->ultimo + 1;
            DB::table('contadores_folio')->where('sucursal_id', $sucursal->id)->where('tipo', $tipo)->update(['ultimo' => $siguiente]);

            return (config('sync.prefijo_folio') ?: $sucursal->codigo).'-'.$tipo.str_pad((string) $siguiente, 6, '0', STR_PAD_LEFT);
        });
    }
}
