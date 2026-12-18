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
        'solo_en_linea' => 'boolean',
        'a_granel' => 'boolean',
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

    /**
     * Cuántas piezas de la unidad dada trae un artículo: 1 si él mismo es de esa unidad,
     * lo anotado en «Contiene» si es de esa unidad, o null si no se sabe.
     */
    public function contenidoEn(int $unidadId): ?float
    {
        if ((int) $this->unidad_medida_id === $unidadId) {
            return 1.0;
        }

        return (int) $this->contiene_unidad_id === $unidadId && $this->cantidad_contenida ? (float) $this->cantidad_contenida : null;
    }

    /** Unidad de medida de lo que trae dentro (dato informativo: la caja trae 12 «piezas»). */
    public function unidadContenida(): BelongsTo
    {
        return $this->belongsTo(UnidadMedida::class, 'contiene_unidad_id');
    }

    /** Nombre de la unidad que contiene: la anotada, o la del artículo enlazado para desempacar. */
    private function nombreContenido(): ?string
    {
        return $this->unidadContenida?->nombre ?? $this->contiene?->unidadMedida?->nombre;
    }

    /** Nombre en minúsculas de lo que contiene («gramos»), para mostrar cuánto entregar. */
    public function unidadContenidaNombre(): ?string
    {
        $n = $this->nombreContenido();

        return $n ? mb_strtolower($n) : null;
    }

    /** "12 Piezas" (con mayúscula) para tablas; null si no se registró qué contiene. */
    public function contenidoLista(): ?string
    {
        $nombre = $this->nombreContenido();
        if (! $nombre || ! $this->cantidad_contenida) {
            return null;
        }
        $n = +$this->cantidad_contenida;

        return $n.' '.$nombre.($n == 1 || str_ends_with(mb_strtolower($nombre), 's') ? '' : 's');
    }

    /** Artículo que viene dentro (ej. la caja contiene 12 piezas de ese artículo), para poder desempacar. */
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
        $escalon = $this->escalonesMayoreo()
            ->filter(fn ($p) => $cantidad >= (float) $p->cantidad_minima)
            ->sortByDesc(fn ($p) => (float) $p->cantidad_minima)
            ->first();

        return min($this->precioVigente(), (float) ($escalon?->precio ?? $this->precio));
    }

    /** Escalones de mayoreo: «desde N piezas, cada una a $X». */
    public function escalonesMayoreo(): \Illuminate\Support\Collection
    {
        return $this->preciosMayoreo->reject(fn ($p) => $p->es_paquete)->values();
    }

    /** Ofertas «N piezas por $X» (por ejemplo 3 por $5). */
    public function ofertasPaquete(): \Illuminate\Support\Collection
    {
        return $this->preciosMayoreo->filter(fn ($p) => $p->es_paquete)->sortBy(fn ($p) => (float) $p->cantidad_minima)->values();
    }

    /**
     * Total de un renglón con la cantidad dada: precio unitario (promoción / mayoreo) y, si hay ofertas «N por $X»,
     * por cada grupo completo de N se cobra el precio del paquete y las que sobran a precio unitario
     * (3 por $5: 3 → $5, 4 → $5 + 1, 6 → $10). Se cobra lo más barato para el cliente.
     */
    public function totalPara(float $cantidad): float
    {
        $unitario = $this->precioPara($cantidad);
        $mejor = $cantidad * $unitario;
        foreach ($this->ofertasPaquete() as $o) {
            $n = (float) $o->cantidad_minima;
            if ($n <= 0 || $cantidad < $n) {
                continue;
            }
            $grupos = floor($cantidad / $n + 1e-9);
            $mejor = min($mejor, $grupos * (float) $o->precio + ($cantidad - $grupos * $n) * $unitario);
        }

        return round($mejor, 2);
    }

    /** Precio efectivo por pieza para esa cantidad (total ÷ cantidad); es lo que se guarda como precio unitario. */
    public function precioEfectivo(float $cantidad): float
    {
        return $cantidad > 0 ? round($this->totalPara($cantidad) / $cantidad, 2) : $this->precioPara($cantidad);
    }

    /** Escalones de mayoreo para el navegador: [[desde, precio], ...] */
    public function mayoreoJson(): array
    {
        return $this->escalonesMayoreo()->map(fn ($p) => [(float) $p->cantidad_minima, (float) $p->precio])->values()->all();
    }

    /** Ofertas «N por $X» para el navegador: [[N, precioDelPaquete], ...] */
    public function paquetesJson(): array
    {
        return $this->ofertasPaquete()->map(fn ($p) => [(float) $p->cantidad_minima, (float) $p->precio])->values()->all();
    }

    /** "20 piezas" si se registró qué contiene (caja, bolsa…); null si no. */
    public function contenidoTexto(): ?string
    {
        if (! $this->cantidad_contenida || ! $this->nombreContenido()) {
            return null;
        }
        $n = +$this->cantidad_contenida;
        $um = mb_strtolower($this->nombreContenido());

        return $n.' '.$um.($n == 1 || str_ends_with($um, 's') ? '' : 's');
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
