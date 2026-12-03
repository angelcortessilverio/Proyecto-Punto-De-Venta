<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class UnidadMedida extends Modelo
{
    protected $table = 'unidades_medida';
    protected $casts = ['activo' => 'boolean'];

    public function articulos(): HasMany
    {
        return $this->hasMany(Articulo::class);
    }
}
