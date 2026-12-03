<?php

namespace App\Services;

use App\Models\PagoEspecial;
use App\Models\PedidoEspecial;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Pedidos especiales por encargo (chocolates de temporada, dulceros…):
 * solicitado → cotizado → aceptado → (anticipo) en_preparacion → listo → (liquidación) entregado.
 * El anticipo lo define quien cotiza; los pagos entran al corte de caja y llevan ticket.
 */
class PedidosEspeciales
{
    public function __construct(private Caja $caja) {}

    public function solicitar(array $datos): PedidoEspecial
    {
        $p = PedidoEspecial::create($datos + ['estado' => PedidoEspecial::SOLICITADO, 'folio' => \App\Support\Folios::generar('E', $datos['sucursal_id'] ?? null)]);

        return $p;
    }

    public function cotizar(PedidoEspecial $p, float $precio, float $anticipo, ?string $notas, ?string $fechaEntrega = null): PedidoEspecial
    {
        if (! in_array($p->estado, [PedidoEspecial::SOLICITADO, PedidoEspecial::COTIZADO, PedidoEspecial::RECHAZADO], true)) {
            throw new InvalidArgumentException('Este pedido ya no se puede cotizar.');
        }
        if ($anticipo > $precio) {
            throw new InvalidArgumentException('El anticipo no puede ser mayor al precio total.');
        }

        $p->update([
            'precio_total' => $precio,
            'anticipo_requerido' => $anticipo,
            'notas_tienda' => $notas,
            'estado' => PedidoEspecial::COTIZADO,
            'cotizado_por' => Auth::id(),
            'cotizado_en' => now(),
            'fecha_entrega' => $fechaEntrega ?? $p->fecha_entrega,
        ]);

        return $p;
    }

    /** El cliente (o el personal en su nombre) acepta o rechaza la cotización. */
    public function responder(PedidoEspecial $p, bool $acepta): PedidoEspecial
    {
        if ($p->estado !== PedidoEspecial::COTIZADO) {
            throw new InvalidArgumentException('Este pedido no tiene una cotización pendiente.');
        }

        if (! $acepta) {
            $p->update(['estado' => PedidoEspecial::RECHAZADO]);

            return $p;
        }

        // Sin anticipo requerido, pasa directo a preparación.
        $p->update(['estado' => (float) $p->anticipo_requerido > 0 ? PedidoEspecial::ACEPTADO : PedidoEspecial::EN_PREPARACION]);

        return $p;
    }

    /** Registra un anticipo o la liquidación; devuelve el pago para imprimir su ticket. */
    public function pagar(PedidoEspecial $p, float $monto, string $metodo, ?float $recibido): PagoEspecial
    {
        $corte = $this->caja->abierta() ?? throw new InvalidArgumentException('Primero abre la caja.');
        if ($this->caja->solicitudPendiente($corte)) {
            throw new InvalidArgumentException('Hay un corte de caja esperando autorización; no se puede cobrar hasta que se resuelva.');
        }

        return DB::transaction(function () use ($p, $monto, $metodo, $recibido, $corte) {
            $p = PedidoEspecial::lockForUpdate()->findOrFail($p->id);
            if (! in_array($p->estado, [PedidoEspecial::COTIZADO, PedidoEspecial::ACEPTADO, PedidoEspecial::EN_PREPARACION, PedidoEspecial::LISTO], true)) {
                throw new InvalidArgumentException('Este pedido no está en un estado en el que se pueda cobrar.');
            }
            if ($monto <= 0 || $monto > $p->saldo) {
                throw new InvalidArgumentException('El monto debe ser mayor a cero y no pasar del saldo ($'.number_format($p->saldo, 2).').');
            }
            if ($metodo === 'efectivo') {
                if ($recibido === null || $recibido < $monto) {
                    throw new InvalidArgumentException('El efectivo recibido no cubre el monto.');
                }
            } else {
                $recibido = $monto;
            }

            $liquida = round($monto, 2) >= round($p->saldo, 2);
            $pago = PagoEspecial::create([
                'folio' => \App\Support\Folios::generar('A', $corte->sucursal_id),
                'pedido_especial_id' => $p->id,
                'corte_id' => $corte->id,
                'usuario_id' => Auth::id(),
                'tipo' => $liquida ? 'liquidacion' : 'anticipo',
                'monto' => $monto,
                'metodo_pago' => $metodo,
                'recibido' => $recibido,
                'cambio' => round($recibido - $monto, 2),
                'fecha' => now(),
            ]);

            $pagado = round((float) $p->pagado + $monto, 2);
            $cambios = ['pagado' => $pagado];
            if ($liquida && $p->estado === PedidoEspecial::LISTO) {
                $cambios['estado'] = PedidoEspecial::ENTREGADO;
            } elseif (in_array($p->estado, [PedidoEspecial::COTIZADO, PedidoEspecial::ACEPTADO], true) && $pagado >= (float) $p->anticipo_requerido) {
                // Con el anticipo cubierto (si estaba cotizado, pagar equivale a aceptar) se empieza a preparar.
                $cambios['estado'] = PedidoEspecial::EN_PREPARACION;
            } elseif ($p->estado === PedidoEspecial::COTIZADO) {
                $cambios['estado'] = PedidoEspecial::ACEPTADO;
            }
            $p->update($cambios);

            return $pago;
        });
    }

    public function marcarListo(PedidoEspecial $p): PedidoEspecial
    {
        if ($p->estado !== PedidoEspecial::EN_PREPARACION) {
            throw new InvalidArgumentException('Solo se marcan listos los pedidos en preparación.');
        }
        $p->update(['estado' => PedidoEspecial::LISTO]);

        return $p;
    }

    /** Entrega un pedido que ya está pagado completo. */
    public function entregar(PedidoEspecial $p): PedidoEspecial
    {
        if ($p->estado !== PedidoEspecial::LISTO) {
            throw new InvalidArgumentException('El pedido aún no está listo.');
        }
        if ($p->saldo > 0) {
            throw new InvalidArgumentException('Falta cobrar $'.number_format($p->saldo, 2).' antes de entregar.');
        }
        $p->update(['estado' => PedidoEspecial::ENTREGADO]);

        return $p;
    }

    /** Cancela; si se pidió, devuelve lo pagado (sale de la caja como devolución). */
    public function cancelar(PedidoEspecial $p, ?string $motivo, bool $devolver, string $metodo = 'efectivo'): ?PagoEspecial
    {
        if (! $p->activo()) {
            throw new InvalidArgumentException('Este pedido ya no está activo.');
        }

        return DB::transaction(function () use ($p, $motivo, $devolver, $metodo) {
            $pago = null;
            if ($devolver && (float) $p->pagado > 0) {
                $corte = $this->caja->abierta() ?? throw new InvalidArgumentException('Abre la caja para registrar la devolución.');
                $pago = PagoEspecial::create([
                    'folio' => \App\Support\Folios::generar('A', $corte->sucursal_id), 'pedido_especial_id' => $p->id, 'corte_id' => $corte->id, 'usuario_id' => Auth::id(),
                    'tipo' => 'devolucion', 'monto' => -(float) $p->pagado, 'metodo_pago' => $metodo, 'fecha' => now(),
                ]);
                $p->pagado = 0;
            }
            $notas = trim(($p->notas_tienda ? $p->notas_tienda."\n" : '').'Cancelado'.($motivo ? ': '.$motivo : '.'));
            $p->update(['estado' => PedidoEspecial::CANCELADO, 'pagado' => $p->pagado, 'notas_tienda' => $notas]);

            return $pago;
        });
    }
}
