<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Producto extends Modelo
{
    use \App\Models\Concerns\ConUuid;

    protected $table = 'productos';
    protected $casts = [
        'visible_tienda' => 'boolean',
        'activo' => 'boolean',
        'fecha_alta' => 'date',
    ];

    public function categoria(): BelongsTo
    {
        return $this->belongsTo(Categoria::class);
    }

    public function marca(): BelongsTo
    {
        return $this->belongsTo(Marca::class);
    }

    public function temporada(): BelongsTo
    {
        return $this->belongsTo(Temporada::class);
    }

    /** Productos que se pueden ver en la tienda hoy: sin temporada o con temporada visible. */
    public function scopeDeTemporadaVisible($q)
    {
        $ocultas = Temporada::idsOcultas();

        return $ocultas->isEmpty() ? $q : $q->where(fn ($w) => $w->whereNull('temporada_id')->orWhereNotIn('temporada_id', $ocultas));
    }

    public function articulos(): HasMany
    {
        return $this->hasMany(Articulo::class);
    }
}
