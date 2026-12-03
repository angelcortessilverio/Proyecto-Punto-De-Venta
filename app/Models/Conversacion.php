<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Conversacion extends Model
{
    use \App\Models\Concerns\ConUuid;

    protected $table = 'conversaciones';
    public $timestamps = false;
    protected $guarded = ['id'];
    protected $casts = ['ultimo_mensaje_en' => 'datetime', 'creado_en' => 'datetime'];

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class);
    }

    public function mensajes(): HasMany
    {
        return $this->hasMany(Mensaje::class)->orderBy('id');
    }

    public function escribir(string $cuerpo, ?int $usuarioId): Mensaje
    {
        $m = $this->mensajes()->create(['cuerpo' => trim($cuerpo), 'usuario_id' => $usuarioId, 'creado_en' => now()]);
        $this->update(['ultimo_mensaje_en' => now()]);

        return $m;
    }
}
