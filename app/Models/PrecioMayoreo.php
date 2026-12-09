<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PrecioMayoreo extends Modelo
{
    use \App\Models\Concerns\ConUuid;

    protected $table = 'precios_mayoreo';
    protected $casts = ['cantidad_minima' => 'decimal:3', 'precio' => 'decimal:2', 'es_paquete' => 'boolean'];

    public function articulo(): BelongsTo
    {
        return $this->belongsTo(Articulo::class);
    }
}
