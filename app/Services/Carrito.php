<?php

namespace App\Services;

use App\Models\Articulo;
use Illuminate\Support\Collection;

/** Carrito de la tienda guardado en la sesión: [articulo_id => cantidad]. */
class Carrito
{
    const CLAVE = 'carrito';

    public function todo(): array
    {
        return session(self::CLAVE, []);
    }

    public function poner(int $articuloId, float $cantidad): void
    {
        $c = $this->todo();
        if ($cantidad > 0) {
            $c[$articuloId] = $cantidad;
        } else {
            unset($c[$articuloId]);
        }
        session([self::CLAVE => $c]);
    }

    public function sumar(int $articuloId, float $cantidad): void
    {
        $this->poner($articuloId, ($this->todo()[$articuloId] ?? 0) + $cantidad);
    }

    public function vaciar(): void
    {
        session()->forget(self::CLAVE);
    }

    public function piezas(): float
    {
        return array_sum($this->todo());
    }

    /** Renglones con su artículo, para mostrar. */
    public function renglones(): Collection
    {
        $c = $this->todo();
        if (! $c) {
            return collect();
        }

        return Articulo::with(['producto', 'unidadMedida', 'preciosMayoreo', 'promocionVigente', 'contiene.unidadMedida', 'unidadContenida'])->whereIn('id', array_keys($c))->get()
            ->map(fn (Articulo $a) => (object) [
                'articulo' => $a,
                'cantidad' => $c[$a->id],
                'precio' => $a->precioEfectivo($c[$a->id]),
                'mayoreo' => $a->totalPara($c[$a->id]) < round($c[$a->id] * $a->precioVigente(), 2),
                'promo' => $a->promocionVigente,
                'subtotal' => $a->totalPara($c[$a->id]),
                'falta' => $c[$a->id] > $a->stock_disponible,
            ]);
    }
}
