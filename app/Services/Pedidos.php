<?php

namespace App\Services;

use App\Models\Articulo;
use App\Models\Cliente;
use App\Models\Pedido;
use App\Models\PedidoEstado;
use App\Models\Venta;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Ciclo de un pedido de la tienda:
 * pendiente → surtiendo → listo → entregado (cobrado en el local)
 * pendiente/surtiendo/listo → vencido (pasaron 24 h) o cancelado. Vencido → reactivar (si hay stock).
 * Mientras está activo, sus piezas quedan en stock_apartado.
 */
class Pedidos
{
    const ACTIVOS = [Pedido::PENDIENTE, Pedido::SURTIENDO, Pedido::LISTO];

    public function __construct(private Inventario $inventario, private Caja $caja) {}

    /** @param array<int, float> $carrito articulo_id => cantidad */
    public function crear(Cliente $cliente, array $carrito, ?string $notas = null): Pedido
    {
        $carrito = array_filter($carrito, fn ($c) => $c > 0);
        if (! $carrito) {
            throw new InvalidArgumentException('Tu carrito está vacío.');
        }

        return DB::transaction(function () use ($cliente, $carrito, $notas) {
            $articulos = $this->bloquear(array_keys($carrito));

            $detalles = [];
            $total = 0;
            foreach ($carrito as $id => $cant) {
                $a = $articulos[$id] ?? throw new InvalidArgumentException('Un producto de tu carrito ya no existe.');
                if (! $a->activo || ! $a->producto->activo || ! $a->producto->visible_tienda
                    || ($a->producto->temporada_id && \App\Models\Temporada::idsOcultas()->contains($a->producto->temporada_id))) {
                    throw new InvalidArgumentException("{$a->producto->nombre} ya no está a la venta.");
                }
                $this->validarDisponible($a, $cant);
                $precio = $a->precioPara($cant);
                $subtotal = round($cant * $precio, 2);
                $total += $subtotal;
                $detalles[] = ['articulo_id' => $id, 'cantidad' => $cant, 'precio_unitario' => $precio, 'subtotal' => $subtotal];
            }

            $pedido = Pedido::create([
                'folio' => \App\Support\Folios::generar('P'),
                'cliente_id' => $cliente->id,
                'estado' => Pedido::PENDIENTE,
                'apartado_en' => now(),
                'vence_en' => now()->addHours(Pedido::HORAS_APARTADO),
                'total' => round($total, 2),
                'notas' => $notas,
            ]);
            $pedido->detalles()->createMany($detalles);

            foreach ($detalles as $d) {
                $articulos[$d['articulo_id']]->increment('stock_apartado', $d['cantidad']);
            }
            $this->historial($pedido, Pedido::PENDIENTE, 'Pedido hecho en la tienda; se apartó el stock por 24 horas.');

            return $pedido;
        });
    }

    /** Cancela o vence el pedido y libera lo apartado. */
    public function liberar(Pedido $pedido, string $estado, ?string $nota = null): Pedido
    {
        return DB::transaction(function () use ($pedido, $estado, $nota) {
            $pedido = Pedido::with('detalles')->lockForUpdate()->findOrFail($pedido->id);
            if (! in_array($pedido->estado, self::ACTIVOS, true)) {
                throw new InvalidArgumentException('Este pedido ya no está activo.');
            }

            $articulos = $this->bloquear($pedido->detalles->pluck('articulo_id')->all());
            foreach ($pedido->detalles as $d) {
                $a = $articulos[$d->articulo_id];
                $a->update(['stock_apartado' => max(0, round((float) $a->stock_apartado - (float) $d->cantidad, 3))]);
            }

            $pedido->update(['estado' => $estado]);
            $this->historial($pedido, $estado, $nota);

            return $pedido;
        });
    }

    public function reactivar(Pedido $pedido): Pedido
    {
        return DB::transaction(function () use ($pedido) {
            $pedido = Pedido::with('detalles')->lockForUpdate()->findOrFail($pedido->id);
            if ($pedido->estado !== Pedido::VENCIDO) {
                throw new InvalidArgumentException('Solo se pueden reactivar pedidos vencidos.');
            }

            $articulos = $this->bloquear($pedido->detalles->pluck('articulo_id')->all());
            foreach ($pedido->detalles as $d) {
                $this->validarDisponible($articulos[$d->articulo_id], (float) $d->cantidad);
            }
            foreach ($pedido->detalles as $d) {
                $articulos[$d->articulo_id]->increment('stock_apartado', $d->cantidad);
                $d->update(['cantidad_surtida' => 0]);
            }

            $pedido->update([
                'estado' => Pedido::PENDIENTE,
                'apartado_en' => now(),
                'vence_en' => now()->addHours(Pedido::HORAS_APARTADO),
                'reactivaciones' => $pedido->reactivaciones + 1,
                'surtido_por' => null,
            ]);
            $this->historial($pedido, Pedido::PENDIENTE, 'Reactivado; se apartó el stock otras 24 horas.');

            return $pedido;
        });
    }

    /**
     * Tras recibir el stock real de la PC: marca los pedidos activos cuyas piezas ya no alcanzan
     * ("existencias insuficientes") y limpia la marca de los que sí. No cancela nada: decide el encargado.
     */
    public function revisarExistencias(): int
    {
        $faltantes = Articulo::with('producto', 'unidadMedida')->whereColumn('stock', '<', 'stock_apartado')->get()->keyBy('id');
        $avisos = [];
        if ($faltantes->isNotEmpty()) {
            $pedidos = Pedido::with('detalles')->whereIn('estado', self::ACTIVOS)
                ->whereHas('detalles', fn ($q) => $q->whereIn('articulo_id', $faltantes->keys()))->get();
            foreach ($pedidos as $p) {
                $lineas = [];
                foreach ($p->detalles as $d) {
                    if ($a = $faltantes->get($d->articulo_id)) {
                        $lineas[] = $a->producto->nombre.' ('.$a->unidadMedida->nombre.'): pide '.(float) $d->cantidad.', hay '.(float) $a->stock;
                    }
                }
                if ($lineas) {
                    $avisos[$p->id] = 'Existencias insuficientes: '.implode('; ', $lineas);
                }
            }
        }

        foreach ($avisos as $id => $texto) {
            Pedido::whereKey($id)->update(['aviso_existencias' => $texto]);
        }
        Pedido::whereNotNull('aviso_existencias')->whereNotIn('id', array_keys($avisos))->update(['aviso_existencias' => null]);

        return count($avisos);
    }

    /** Vence los pedidos cuyo plazo ya pasó. Devuelve cuántos venció. */
    public function vencerAtrasados(): int
    {
        $n = 0;
        Pedido::whereIn('estado', self::ACTIVOS)->where('vence_en', '<', now())->pluck('id')
            ->each(function ($id) use (&$n) {
                try {
                    $this->liberar(Pedido::find($id), Pedido::VENCIDO, 'Venció el plazo de 24 horas; se liberó el stock.');
                    $n++;
                } catch (InvalidArgumentException) {
                    // Otro proceso ya lo movió.
                }
            });

        return $n;
    }

    /** Marca una pieza surtida escaneando su código. Devuelve el detalle actualizado. */
    public function surtir(Pedido $pedido, string $codigo, float $delta = 1)
    {
        return DB::transaction(function () use ($pedido, $codigo, $delta) {
            $pedido = Pedido::lockForUpdate()->findOrFail($pedido->id);
            if (! in_array($pedido->estado, [Pedido::PENDIENTE, Pedido::SURTIENDO, Pedido::LISTO], true)) {
                throw new InvalidArgumentException('Este pedido ya no se puede surtir.');
            }

            $detalle = $pedido->detalles()->whereHas('articulo', fn ($q) => $q->where('codigo_barras', trim($codigo)))
                ->with('articulo.producto')->first();
            if (! $detalle) {
                throw new InvalidArgumentException("El código {$codigo} no es parte de este pedido.");
            }

            $nueva = round((float) $detalle->cantidad_surtida + $delta, 3);
            if ($nueva > (float) $detalle->cantidad) {
                throw new InvalidArgumentException("Ya está completo: {$detalle->articulo->producto->nombre} lleva ".(+$detalle->cantidad).'.');
            }
            $detalle->update(['cantidad_surtida' => max(0, $nueva)]);

            if ($pedido->estado === Pedido::PENDIENTE) {
                $pedido->update(['estado' => Pedido::SURTIENDO, 'surtido_por' => Auth::id()]);
                $this->historial($pedido, Pedido::SURTIENDO, 'Se empezó a surtir.');
            }

            return $detalle;
        });
    }

    public function marcarListo(Pedido $pedido): Pedido
    {
        $pedido->load('detalles');
        if (! in_array($pedido->estado, [Pedido::PENDIENTE, Pedido::SURTIENDO], true)) {
            throw new InvalidArgumentException('Este pedido no está en surtido.');
        }
        if ($pedido->detalles->sum(fn ($d) => (float) $d->cantidad_surtida) <= 0) {
            throw new InvalidArgumentException('Surte al menos un producto antes de marcarlo listo.');
        }

        $pedido->update(['estado' => Pedido::LISTO, 'surtido_por' => $pedido->surtido_por ?? Auth::id()]);
        $faltan = $pedido->detalles->filter(fn ($d) => (float) $d->cantidad_surtida < (float) $d->cantidad)->count();
        $this->historial($pedido, Pedido::LISTO, $faltan ? "Listo para recoger, con {$faltan} producto(s) incompleto(s)." : 'Listo para recoger.');

        return $pedido;
    }

    /**
     * El cliente pasa por su pedido: se cobra lo surtido, se libera lo apartado
     * y se descuenta del stock físico. Crea la venta ligada al pedido.
     */
    public function cobrar(Pedido $pedido, string $metodo, ?float $recibido): Venta
    {
        $corte = $this->caja->abierta() ?? throw new InvalidArgumentException('Primero abre la caja.');
        if ($this->caja->solicitudPendiente($corte)) {
            throw new InvalidArgumentException('Hay un corte de caja esperando autorización; no se puede cobrar hasta que se resuelva.');
        }

        return DB::transaction(function () use ($pedido, $metodo, $recibido, $corte) {
            $pedido = Pedido::with('detalles')->lockForUpdate()->findOrFail($pedido->id);
            if ($pedido->estado !== Pedido::LISTO) {
                throw new InvalidArgumentException('Solo se cobran pedidos marcados como listos.');
            }

            $articulos = $this->bloquear($pedido->detalles->pluck('articulo_id')->all());
            $total = 0;
            $renglones = [];
            foreach ($pedido->detalles as $d) {
                $surtida = (float) $d->cantidad_surtida;
                if ($surtida > 0) {
                    $sub = round($surtida * (float) $d->precio_unitario, 2);
                    $total += $sub;
                    $renglones[] = ['articulo_id' => $d->articulo_id, 'cantidad' => $surtida, 'precio_unitario' => $d->precio_unitario, 'costo_unitario' => $articulos[$d->articulo_id]->costo, 'subtotal' => $sub];
                }
            }
            $total = round($total, 2);

            if ($metodo === 'efectivo') {
                if ($recibido === null || $recibido < $total) {
                    throw new InvalidArgumentException('El efectivo recibido no cubre el total.');
                }
            } else {
                $recibido = $total;
            }

            // Libera todo lo apartado; lo surtido sale del stock físico como venta.
            foreach ($pedido->detalles as $d) {
                $a = $articulos[$d->articulo_id];
                $a->update(['stock_apartado' => max(0, round((float) $a->stock_apartado - (float) $d->cantidad, 3))]);
            }

            $venta = Venta::create([
                'folio' => \App\Support\Folios::generar('V', $corte->sucursal_id),
                'corte_id' => $corte->id,
                'usuario_id' => Auth::id(),
                'pedido_id' => $pedido->id,
                'total' => $total,
                'metodo_pago' => $metodo,
                'recibido' => $recibido,
                'cambio' => round($recibido - $total, 2),
                'estado' => 'completada',
                'fecha' => now(),
            ]);
            $venta->detalles()->createMany($renglones);

            foreach ($renglones as $r) {
                $this->inventario->mover($r['articulo_id'], Inventario::VENTA, -$r['cantidad'], 'escaneo', [
                    'venta_id' => $venta->id, 'nota' => 'Pedido '.$pedido->folio,
                ]);
            }

            $pedido->update(['estado' => Pedido::ENTREGADO, 'total' => $total]);
            $this->historial($pedido, Pedido::ENTREGADO, "Entregado y cobrado (venta {$venta->folio}).");

            return $venta;
        });
    }

    private function bloquear(array $ids)
    {
        return Articulo::with(['producto', 'preciosMayoreo', 'unidadMedida', 'promocionVigente'])->whereIn('id', $ids)->lockForUpdate()->get()->keyBy('id');
    }

    private function validarDisponible(Articulo $a, float $cant): void
    {
        if ($cant > $a->stock_disponible) {
            $hay = max(0, $a->stock_disponible);
            throw new InvalidArgumentException("De {$a->producto->nombre} ({$a->unidadMedida?->nombre}) solo hay {$hay} disponibles.");
        }
    }

    private function historial(Pedido $pedido, string $estado, ?string $nota): void
    {
        PedidoEstado::create([
            'pedido_id' => $pedido->id,
            'estado' => $estado,
            'usuario_id' => Auth::guard('web')->id(),
            'fecha' => now(),
            'nota' => $nota,
        ]);
    }
}
