<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Articulo extends Modelo
{
    use \App\Models\Concerns\ConUuid;

    protected $table = 'articulos';
    protected $casts = [
        'precio' => 'decimal:2',
        'costo' => 'decimal:2',
        'stock' => 'decimal:3',
        'stock_apartado' => 'decimal:3',
        'stock_minimo' => 'decimal:3',
        'cantidad_contenida' => 'decimal:3',
        'fecha_ultima_compra' => 'date',
        'activo' => 'boolean',
    ];

    /** El stock ya queda en movimientos_inventario; no duplicarlo en bitácora. */
    public function camposSinBitacora(): array
    {
        return ['stock', 'stock_apartado', 'fecha_ultima_compra'];
    }

    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class);
    }

    public function unidadMedida(): BelongsTo
    {
        return $this->belongsTo(UnidadMedida::class);
    }

    /** Artículo que viene dentro (ej. la caja contiene 12 piezas de ese artículo). */
    public function contiene(): BelongsTo
    {
        return $this->belongsTo(Articulo::class, 'contiene_articulo_id');
    }

    public function preciosMayoreo(): HasMany
    {
        return $this->hasMany(PrecioMayoreo::class)->orderBy('cantidad_minima');
    }

    public function promociones(): HasMany
    {
        return $this->hasMany(Promocion::class);
    }

    /** Promoción vigente hoy (si hay varias, la más reciente). */
    public function promocionVigente(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(Promocion::class)->vigentes()->orderBy('id', 'desc');
    }

    /** Precio de una pieza hoy: el normal o el de promoción. */
    public function precioVigente(): float
    {
        return $this->promocionVigente ? $this->promocionVigente->aplicar((float) $this->precio) : (float) $this->precio;
    }

    /**
     * Precio unitario según la cantidad: el menor entre la promoción vigente
     * y el escalón de mayoreo alcanzado (no se suman, gana el mejor para el cliente).
     */
    public function precioPara(float $cantidad): float
    {
        $escalon = $this->preciosMayoreo
            ->filter(fn ($p) => $cantidad >= (float) $p->cantidad_minima)
            ->sortByDesc(fn ($p) => (float) $p->cantidad_minima)
            ->first();

        return min($this->precioVigente(), (float) ($escalon?->precio ?? $this->precio));
    }

    /** Escalones para el navegador: [[desde, precio], ...] */
    public function mayoreoJson(): array
    {
        return $this->preciosMayoreo->map(fn ($p) => [(float) $p->cantidad_minima, (float) $p->precio])->values()->all();
    }

    /** "20 piezas" si se registró qué contiene (caja, bolsa…); null si no. */
    public function contenidoTexto(): ?string
    {
        if (! $this->contiene_articulo_id || ! $this->cantidad_contenida) {
            return null;
        }
        $n = +$this->cantidad_contenida;
        $um = mb_strtolower($this->contiene?->unidadMedida?->nombre ?? 'pieza');

        return $n.' '.$um.($n == 1 ? '' : 's');
    }

    /** Precio por unidad contenida (ej. lo que sale cada pieza de la caja). */
    public function precioPorContenido(?float $precio = null): ?float
    {
        return $this->cantidad_contenida ? round(($precio ?? $this->precioVigente()) / (float) $this->cantidad_contenida, 2) : null;
    }

    public function movimientos(): HasMany
    {
        return $this->hasMany(MovimientoInventario::class);
    }

    /** Stock que el cliente puede pedir: físico menos apartado. */
    protected function stockDisponible(): Attribute
    {
        return Attribute::get(fn () => (float) $this->stock - (float) $this->stock_apartado);
    }

    public static function porCodigo(string $codigo): ?self
    {
        return static::where('codigo_barras', trim($codigo))->first();
    }
}
