<?php

namespace App\Services;

use App\Models\Articulo;
use App\Models\Venta;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class Ventas
{
    public function __construct(private Inventario $inventario, private Caja $caja) {}

    /**
     * Venta de mostrador. $renglones = [['articulo_id' => 1, 'cantidad' => 2], ...]
     * Los precios se toman de la base, no del navegador.
     */
    public function mostrador(array $renglones, string $metodo, ?float $recibido): Venta
    {
        $corte = $this->caja->abierta();
        if (! $corte) {
            throw new InvalidArgumentException('Primero abre la caja.');
        }
        if ($this->caja->solicitudPendiente($corte)) {
            throw new InvalidArgumentException('Hay un corte de caja esperando autorización; no se puede vender hasta que se resuelva.');
        }

        // Junta renglones repetidos del mismo artículo.
        $cantidades = [];
        foreach ($renglones as $r) {
            $cantidades[(int) $r['articulo_id']] = ($cantidades[(int) $r['articulo_id']] ?? 0) + (float) $r['cantidad'];
        }
        if (! $cantidades) {
            throw new InvalidArgumentException('El ticket está vacío.');
        }

        return DB::transaction(function () use ($cantidades, $metodo, $recibido, $corte) {
            $articulos = Articulo::with(['producto', 'preciosMayoreo', 'promocionVigente'])->whereIn('id', array_keys($cantidades))
                ->lockForUpdate()->get()->keyBy('id');

            $total = 0;
            $detalles = [];
            foreach ($cantidades as $id => $cant) {
                $a = $articulos[$id] ?? throw new InvalidArgumentException('Artículo no encontrado.');
                if ($a->solo_en_linea) {
                    throw new InvalidArgumentException("{$a->producto->nombre} solo se vende en línea.");
                }
                if ($cant <= 0) {
                    throw new InvalidArgumentException("Cantidad inválida para {$a->producto->nombre}.");
                }
                if ($cant > $a->stock_disponible) {
                    throw new InvalidArgumentException(
                        "No alcanza {$a->producto->nombre}: hay {$a->stock_disponible} disponibles"
                        .($a->stock_apartado > 0 ? " (y {$a->stock_apartado} apartados en pedidos)." : '.'));
                }
                $subtotal = $a->totalPara($cant);
                $precio = $a->precioEfectivo($cant);
                $total += $subtotal;
                $detalles[] = ['articulo_id' => $id, 'cantidad' => $cant, 'precio_unitario' => $precio, 'costo_unitario' => $a->costo, 'subtotal' => $subtotal];
            }
            $total = round($total, 2);

            if ($metodo === 'efectivo') {
                if ($recibido === null || $recibido < $total) {
                    throw new InvalidArgumentException('El efectivo recibido no cubre el total.');
                }
            } else {
                $recibido = $total;
            }

            $venta = Venta::create([
                'folio' => \App\Support\Folios::generar('V', $corte->sucursal_id),
                'corte_id' => $corte->id,
                'usuario_id' => Auth::id(),
                'total' => $total,
                'metodo_pago' => $metodo,
                'recibido' => $recibido,
                'cambio' => round($recibido - $total, 2),
                'estado' => 'completada',
                'fecha' => now(),
            ]);
            $venta->detalles()->createMany($detalles);

            foreach ($detalles as $d) {
                $this->inventario->mover($d['articulo_id'], Inventario::VENTA, -$d['cantidad'], 'escaneo', ['venta_id' => $venta->id]);
            }

            return $venta;
        });
    }

    /** Cancela una venta y regresa la mercancía al stock. */
    public function cancelar(Venta $venta, ?string $motivo): Venta
    {
        return DB::transaction(function () use ($venta, $motivo) {
            $venta = Venta::with('detalles')->lockForUpdate()->findOrFail($venta->id);
            if ($venta->estado === 'cancelada') {
                throw new InvalidArgumentException('La venta ya estaba cancelada.');
            }
            if ($venta->corte->estado !== 'abierto') {
                throw new InvalidArgumentException('No se puede cancelar: su corte de caja ya se cerró.');
            }

            foreach ($venta->detalles as $d) {
                $this->inventario->mover($d->articulo_id, Inventario::CANCELACION, (float) $d->cantidad, 'escaneo', [
                    'venta_id' => $venta->id,
                    'nota' => 'Cancelación de '.$venta->folio.($motivo ? ': '.$motivo : ''),
                ]);
            }
            $venta->update(['estado' => 'cancelada']);

            return $venta;
        });
    }
}
