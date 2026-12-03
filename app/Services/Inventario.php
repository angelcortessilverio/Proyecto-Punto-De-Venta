<?php

namespace App\Services;

use App\Models\Articulo;
use App\Models\MovimientoInventario;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Único punto por donde cambia el stock físico de un artículo.
 * Cada cambio deja su renglón en movimientos_inventario (kardex).
 */
class Inventario
{
    const ENTRADA = 'entrada';
    const VENTA = 'venta';
    const AJUSTE = 'ajuste';
    const DESEMPAQUE_SALIDA = 'desempaque_salida';
    const DESEMPAQUE_ENTRADA = 'desempaque_entrada';
    const MERMA = 'merma';
    const CANCELACION = 'cancelacion';

    /**
     * Abre $cajas unidades de un artículo que "contiene" otro (ej. 1 caja → 12 piezas).
     * Solo se pueden abrir cajas disponibles (no apartadas en pedidos).
     */
    public function desempacar(Articulo $caja, float $cajas, string $metodo = 'escaneo'): array
    {
        return DB::transaction(function () use ($caja, $cajas, $metodo) {
            $caja = Articulo::with(['producto', 'contiene.unidadMedida', 'unidadMedida'])->lockForUpdate()->findOrFail($caja->id);
            if (! $caja->contiene || ! $caja->cantidad_contenida) {
                throw new InvalidArgumentException("{$caja->producto->nombre} ({$caja->unidadMedida->nombre}) no tiene configurado qué contiene.");
            }
            if ($cajas <= 0 || $cajas > $caja->stock_disponible) {
                throw new InvalidArgumentException("Solo hay {$caja->stock_disponible} {$caja->unidadMedida->nombre}(s) disponibles para abrir.");
            }

            $piezas = round($cajas * (float) $caja->cantidad_contenida, 3);
            $nota = "Desempaque: {$cajas} {$caja->unidadMedida->nombre} → {$piezas} {$caja->contiene->unidadMedida->nombre}";
            $salida = $this->mover($caja, self::DESEMPAQUE_SALIDA, -$cajas, $metodo, ['nota' => $nota]);
            $entrada = $this->mover($caja->contiene, self::DESEMPAQUE_ENTRADA, $piezas, $metodo, ['nota' => $nota]);

            return [$salida, $entrada];
        });
    }

    /** Ajusta el stock al conteo físico. Devuelve null si no había diferencia. */
    public function ajustarConteo(Articulo $articulo, float $conteo, string $metodo, ?string $nota = null): ?MovimientoInventario
    {
        return DB::transaction(function () use ($articulo, $conteo, $metodo, $nota) {
            $articulo = Articulo::lockForUpdate()->findOrFail($articulo->id);
            if ($conteo < (float) $articulo->stock_apartado) {
                throw new InvalidArgumentException("No puede quedar menos de lo apartado en pedidos ({$articulo->stock_apartado}). Cancela o surte esos pedidos primero.");
            }
            $diferencia = round($conteo - (float) $articulo->stock, 3);
            if ($diferencia == 0) {
                return null;
            }

            return $this->mover($articulo, self::AJUSTE, $diferencia, $metodo, ['nota' => $nota ?: 'Ajuste por conteo físico']);
        });
    }

    /**
     * @param  float  $cantidad  positiva entra, negativa sale
     * @param  string  $metodo  escaneo | manual
     */
    public function mover(Articulo|int $articulo, string $tipo, float $cantidad, string $metodo = 'escaneo', array $extra = []): MovimientoInventario
    {
        if ($cantidad == 0) {
            throw new InvalidArgumentException('La cantidad no puede ser cero.');
        }

        return DB::transaction(function () use ($articulo, $tipo, $cantidad, $metodo, $extra) {
            $id = $articulo instanceof Articulo ? $articulo->id : $articulo;
            $articulo = Articulo::lockForUpdate()->findOrFail($id);

            $nuevo = round((float) $articulo->stock + $cantidad, 3);
            if ($nuevo < 0) {
                throw new InvalidArgumentException("Stock insuficiente de {$articulo->codigo_barras}: hay {$articulo->stock}.");
            }

            $cambios = ['stock' => $nuevo];
            if ($tipo === self::ENTRADA) {
                $cambios['fecha_ultima_compra'] = now()->toDateString();
                if (! empty($extra['costo_unitario'])) {
                    $cambios['costo'] = $extra['costo_unitario'];
                }
            }
            $articulo->update($cambios);

            return MovimientoInventario::create([
                'articulo_id' => $articulo->id,
                'tipo' => $tipo,
                'cantidad' => $cantidad,
                'stock_resultante' => $nuevo,
                'metodo' => $metodo,
                'usuario_id' => Auth::guard('web')->id(),
                'venta_id' => $extra['venta_id'] ?? null,
                'costo_unitario' => $extra['costo_unitario'] ?? null,
                'nota' => $extra['nota'] ?? null,
                'fecha' => now(),
            ]);
        });
    }
}
