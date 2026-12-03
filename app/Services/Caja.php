<?php

namespace App\Services;

use App\Models\CorteCaja;
use App\Models\SolicitudCorte;
use App\Models\Usuario;
use App\Models\Venta;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Apertura y corte de la caja (una sola caja en la tienda). */
class Caja
{
    public function abierta(): ?CorteCaja
    {
        return CorteCaja::where('estado', 'abierto')->where('sucursal_id', \App\Models\Sucursal::actualId())->latest('id')->first();
    }

    public function abrir(float $fondo): CorteCaja
    {
        return DB::transaction(function () use ($fondo) {
            if (CorteCaja::where('estado', 'abierto')->where('sucursal_id', \App\Models\Sucursal::actualId())->lockForUpdate()->exists()) {
                throw new InvalidArgumentException('Ya hay una caja abierta.');
            }

            return CorteCaja::create([
                'abierto_por' => Auth::id(),
                'fondo_inicial' => $fondo,
                'abierto_en' => now(),
                'estado' => 'abierto',
            ]);
        });
    }

    /** Totales del corte: ventas por forma de pago y efectivo que debe haber. */
    public function resumen(CorteCaja $corte): array
    {
        $porMetodo = Venta::where('corte_id', $corte->id)->where('estado', 'completada')
            ->selectRaw('metodo_pago, COUNT(*) as ventas, SUM(total) as total')
            ->groupBy('metodo_pago')->get()->keyBy('metodo_pago');

        // Anticipos y liquidaciones de pedidos especiales (las devoluciones vienen en negativo).
        $especiales = \App\Models\PagoEspecial::where('corte_id', $corte->id)
            ->selectRaw('metodo_pago, COUNT(*) as pagos, SUM(monto) as total')->groupBy('metodo_pago')->get()->keyBy('metodo_pago');

        $efectivo = (float) ($porMetodo['efectivo']->total ?? 0) + (float) ($especiales['efectivo']->total ?? 0);

        return [
            'por_metodo' => $porMetodo,
            'ventas' => (int) $porMetodo->sum('ventas'),
            'total' => (float) $porMetodo->sum('total'),
            'canceladas' => Venta::where('corte_id', $corte->id)->where('estado', 'cancelada')->count(),
            'especiales' => $especiales,
            'especiales_total' => (float) $especiales->sum('total'),
            'efectivo_esperado' => round((float) $corte->fondo_inicial + $efectivo, 2),
        ];
    }

    /** Cierra la caja. Lo autoriza un encargado o superior. */
    public function cerrar(CorteCaja $corte, float $contado, Usuario $autoriza, ?string $notas = null,
                           ?int $cerradoPor = null, ?string $notasAutorizacion = null): CorteCaja
    {
        if (! $autoriza->tieneNivel(\App\Models\Rol::ENCARGADO)) {
            throw new InvalidArgumentException('El corte lo debe autorizar un encargado, el dueño o el administrador.');
        }

        return DB::transaction(function () use ($corte, $contado, $autoriza, $notas, $cerradoPor, $notasAutorizacion) {
            $corte = CorteCaja::lockForUpdate()->findOrFail($corte->id);
            if ($corte->estado !== 'abierto') {
                throw new InvalidArgumentException('Esta caja ya estaba cerrada.');
            }

            // Una solicitud a distancia pendiente queda resuelta por este corte.
            SolicitudCorte::where('corte_id', $corte->id)->where('estado', SolicitudCorte::PENDIENTE)
                ->update(['estado' => SolicitudCorte::RETIRADA, 'resuelto_en' => now()]);

            $esperado = $this->resumen($corte)['efectivo_esperado'];
            $corte->update([
                'notas_autorizacion' => $notasAutorizacion,
                'cerrado_en' => now(),
                'cerrado_por' => $cerradoPor ?? Auth::id(),
                'autorizado_por' => $autoriza->id,
                'efectivo_esperado' => $esperado,
                'efectivo_contado' => $contado,
                'diferencia' => round($contado - $esperado, 2),
                'estado' => 'cerrado',
                'notas' => $notas,
            ]);

            return $corte;
        });
    }

    public function solicitudPendiente(CorteCaja $corte): ?SolicitudCorte
    {
        return SolicitudCorte::where('corte_id', $corte->id)->where('estado', SolicitudCorte::PENDIENTE)->first();
    }

    /** El empleado pide el corte a distancia. Mientras está pendiente no se puede vender. */
    public function solicitar(CorteCaja $corte, float $contado, ?string $notas): SolicitudCorte
    {
        return DB::transaction(function () use ($corte, $contado, $notas) {
            $corte = CorteCaja::lockForUpdate()->findOrFail($corte->id);
            if ($corte->estado !== 'abierto') {
                throw new InvalidArgumentException('Esta caja ya está cerrada.');
            }
            if ($this->solicitudPendiente($corte)) {
                throw new InvalidArgumentException('Ya hay una solicitud de corte esperando autorización.');
            }

            return SolicitudCorte::create([
                'corte_id' => $corte->id,
                'solicitado_por' => Auth::id(),
                'efectivo_contado' => $contado,
                'efectivo_esperado' => $this->resumen($corte)['efectivo_esperado'],
                'notas_empleado' => $notas,
                'estado' => SolicitudCorte::PENDIENTE,
                'creado_en' => now(),
            ]);
        });
    }

    /** El encargado autoriza (cierra la caja) o rechaza (la caja sigue abierta). */
    public function resolver(SolicitudCorte $solicitud, bool $autorizar, Usuario $encargado, ?string $notas): SolicitudCorte
    {
        return DB::transaction(function () use ($solicitud, $autorizar, $encargado, $notas) {
            $solicitud = SolicitudCorte::lockForUpdate()->findOrFail($solicitud->id);
            if ($solicitud->estado !== SolicitudCorte::PENDIENTE) {
                throw new InvalidArgumentException('Esta solicitud ya fue atendida.');
            }

            if ($autorizar) {
                $this->cerrar($solicitud->corte, (float) $solicitud->efectivo_contado, $encargado,
                    $solicitud->notas_empleado, $solicitud->solicitado_por, $notas);
            }

            $solicitud->update([
                'estado' => $autorizar ? SolicitudCorte::AUTORIZADA : SolicitudCorte::RECHAZADA,
                'resuelto_por' => $encargado->id,
                'notas_encargado' => $notas,
                'resuelto_en' => now(),
            ]);

            return $solicitud;
        });
    }

    /** El empleado retira su solicitud (por ejemplo, para recontar). */
    public function retirar(SolicitudCorte $solicitud): void
    {
        if ($solicitud->estado === SolicitudCorte::PENDIENTE) {
            $solicitud->update(['estado' => SolicitudCorte::RETIRADA, 'resuelto_en' => now()]);
        }
    }
}
