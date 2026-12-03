<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Banner extends Modelo
{
    use \App\Models\Concerns\ConUuid;

    protected $table = 'banners';
    protected $casts = ['activo' => 'boolean'];

    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class);
    }
}
