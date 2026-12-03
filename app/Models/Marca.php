<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Marca extends Modelo
{
    use \App\Models\Concerns\ConUuid;

    protected $table = 'marcas';
    protected $casts = ['activo' => 'boolean'];

    public function productos(): HasMany
    {
        return $this->hasMany(Producto::class);
    }

    public static function slugPara(string $nombre, ?int $ignorar = null): string
    {
        $base = Str::slug($nombre) ?: 'marca';
        $slug = $base;
        for ($i = 2; static::where('slug', $slug)->when($ignorar, fn ($q) => $q->whereKeyNot($ignorar))->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }
}
