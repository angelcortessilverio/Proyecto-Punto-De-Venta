<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Categoria extends Modelo
{
    use \App\Models\Concerns\ConUuid;

    protected $table = 'categorias';
    protected $casts = ['activo' => 'boolean'];

    public function padre(): BelongsTo
    {
        return $this->belongsTo(Categoria::class, 'padre_id');
    }

    public function subcategorias(): HasMany
    {
        return $this->hasMany(Categoria::class, 'padre_id');
    }

    public function productos(): HasMany
    {
        return $this->hasMany(Producto::class);
    }
}
