<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ModeloEspecial extends Modelo
{
    use \App\Models\Concerns\ConUuid;

    protected $table = 'modelos_especiales';
    protected $casts = ['precio_base' => 'decimal:2', 'activo' => 'boolean'];

    public function temporada(): BelongsTo
    {
        return $this->belongsTo(Temporada::class);
    }
}
