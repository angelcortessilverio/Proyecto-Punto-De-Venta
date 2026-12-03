<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Promocion extends Modelo
{
    use \App\Models\Concerns\ConUuid;

    protected $table = 'promociones';
    protected $casts = [
        'valor' => 'decimal:2',
        'inicia' => 'datetime',
        'termina' => 'datetime',
        'activo' => 'boolean',
    ];

    public function articulo(): BelongsTo
    {
        return $this->belongsTo(Articulo::class);
    }

    public function scopeVigentes(Builder $q): Builder
    {
        return $q->where('activo', true)->where('inicia', '<=', now())
            ->where(fn ($w) => $w->whereNull('termina')->orWhere('termina', '>=', now()));
    }

    /** Precio con la promoción aplicada a un precio normal. */
    public function aplicar(float $precioNormal): float
    {
        $p = $this->tipo === 'porcentaje'
            ? $precioNormal * (1 - (float) $this->valor / 100)
            : (float) $this->valor;

        return round(max(0, min($p, $precioNormal)), 2);
    }

    public function getVigenteAttribute(): bool
    {
        return $this->activo && $this->inicia <= now() && (! $this->termina || $this->termina >= now());
    }

    public function getDescripcionAttribute(): string
    {
        return $this->tipo === 'porcentaje' ? '-'.(+$this->valor).'%' : 'Precio especial $'.number_format($this->valor, 2);
    }
}
