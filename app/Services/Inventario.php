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
    const EMPAQUE_SALIDA = 'empaque_salida';
    const EMPAQUE_ENTRADA = 'empaque_entrada';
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

    /**
     * Artículos del mismo producto en los que se puede empaquetar $origen: los que declaran cuántas piezas traen
     * de una unidad que $origen también trae (una bolsa de 30 piezas, o piezas sueltas, en bolsitas de 5 piezas).
     *
     * @return \Illuminate\Support\Collection<int, Articulo>
     */
    public function empaquetables(Articulo $origen): \Illuminate\Support\Collection
    {
        return Articulo::with(['unidadMedida', 'unidadContenida'])
            ->where('producto_id', $origen->producto_id)->where('id', '!=', $origen->id)->where('activo', true)
            ->whereNotNull('contiene_unidad_id')->whereNotNull('cantidad_contenida')->get()
            ->filter(fn (Articulo $d) => $origen->contenidoEn((int) $d->contiene_unidad_id) !== null)
            ->values();
    }

    /**
     * Empaqueta: saca de $origen (abriendo $cantidad bolsas, o usando $cantidad piezas sueltas) y arma paquetes de $destino.
     * Ej.: 1 bolsa de 30 piezas → 6 bolsitas de 5. No hace falta vender por pieza: lo que no alcanza para otro paquete:
     *  - si se parte de piezas sueltas, simplemente se quedan sueltas;
     *  - si se abrió una bolsa y el producto tiene artículo «pieza», las sobrantes pasan a él;
     *  - si no lo tiene, se quedan en la bolsa: solo se descuenta la fracción usada (24 de 30 = 0.8 bolsa).
     *
     * @return array{paquetes:int, usado:float, sobrante:float, a_piezas:bool, salida:MovimientoInventario, entrada:MovimientoInventario}
     */
    public function empaquetar(Articulo $origen, float $cantidad, Articulo $destino, string $metodo = 'escaneo'): array
    {
        return DB::transaction(function () use ($origen, $cantidad, $destino, $metodo) {
            $origen = Articulo::with(['producto', 'unidadMedida', 'unidadContenida'])->lockForUpdate()->findOrFail($origen->id);
            $destino = Articulo::with(['unidadMedida', 'unidadContenida'])->lockForUpdate()->findOrFail($destino->id);
            $unidad = (int) $destino->contiene_unidad_id;
            $porOrigen = $unidad ? $origen->contenidoEn($unidad) : null;
            $porPaquete = (float) $destino->cantidad_contenida;

            if ($destino->producto_id !== $origen->producto_id || $destino->id === $origen->id || $porOrigen === null || $porPaquete <= 0) {
                throw new InvalidArgumentException('Ese artículo no se puede empaquetar de esa forma: revisa lo que «contiene» cada uno.');
            }
            if ($cantidad <= 0 || $cantidad > $origen->stock_disponible) {
                throw new InvalidArgumentException("Solo hay {$origen->stock_disponible} {$origen->unidadMedida->nombre}(s) disponibles de {$origen->producto->nombre}.");
            }

            $total = round($cantidad * $porOrigen, 3);
            // La fracción de bolsa se guarda con 3 decimales: se tolera ese redondeo para no perder un paquete (9.99 = 10).
            $paquetes = (int) floor(($total + $porOrigen * 0.0006) / $porPaquete + 1e-9);
            if ($paquetes < 1) {
                throw new InvalidArgumentException('No alcanza ni para un paquete: se necesitan '.(+$porPaquete).' y hay '.(+$total).'.');
            }
            $usado = round($paquetes * $porPaquete, 3);
            $sobrante = max(0.0, round($total - $usado, 3));

            // Piezas sueltas: solo se toman las que entran en paquetes.
            $sueltas = $porOrigen == 1.0 && (int) $origen->unidad_medida_id === $unidad;
            $salen = $sueltas ? $usado : $cantidad;
            $piezas = null;
            if (! $sueltas && $sobrante > 0) {
                $piezas = Articulo::where('producto_id', $origen->producto_id)->where('unidad_medida_id', $unidad)->lockForUpdate()->first();
                if (! $piezas) {
                    $salen = min($cantidad, round($usado / $porOrigen, 3));
                }
            }

            $nota = "Empaque: {$salen} {$origen->unidadMedida->nombre} → {$paquetes} {$destino->unidadMedida->nombre} de {$destino->contenidoTexto()}";
            $salida = $this->mover($origen, self::EMPAQUE_SALIDA, -$salen, $metodo, ['nota' => $nota]);
            $entrada = $this->mover($destino, self::EMPAQUE_ENTRADA, $paquetes, $metodo, ['nota' => $nota]);
            if ($piezas) {
                $this->mover($piezas, self::EMPAQUE_ENTRADA, $sobrante, $metodo, ['nota' => $nota.' (sobrante)']);
            }

            // Si el paquete aún no tiene costo, se calcula con el de lo que se usó.
            if ((float) $destino->costo <= 0 && (float) $origen->costo > 0) {
                $destino->update(['costo' => round((float) $origen->costo / $porOrigen * $porPaquete, 2)]);
            }

            return ['paquetes' => $paquetes, 'usado' => $salen, 'sobrante' => $sueltas ? 0.0 : $sobrante, 'a_piezas' => (bool) $piezas, 'salida' => $salida, 'entrada' => $entrada];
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
