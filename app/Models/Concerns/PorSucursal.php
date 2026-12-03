<?php

namespace App\Models\Concerns;

use App\Models\Sucursal;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Todo registro de movimiento pertenece a una sucursal (por defecto, la de quien lo crea). */
trait PorSucursal
{
    public static function bootPorSucursal(): void
    {
        static::creating(function ($model) {
            $model->sucursal_id ??= Sucursal::actualId();
        });
    }

    public function sucursal(): BelongsTo
    {
        return $this->belongsTo(Sucursal::class);
    }
}
