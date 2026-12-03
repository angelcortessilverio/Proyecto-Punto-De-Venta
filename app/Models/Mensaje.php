<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** usuario_id null = lo escribió el cliente; leido_en = cuándo lo leyó la otra parte. */
class Mensaje extends Model
{
    use \App\Models\Concerns\ConUuid;

    protected $table = 'mensajes';
    public $timestamps = false;
    protected $guarded = ['id'];
    protected $casts = ['leido_en' => 'datetime', 'creado_en' => 'datetime'];

    public function conversacion(): BelongsTo
    {
        return $this->belongsTo(Conversacion::class);
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class);
    }

    public function json(): array
    {
        return [
            'id' => $this->id,
            'cuerpo' => $this->cuerpo,
            'de_tienda' => $this->usuario_id !== null,
            'autor' => $this->usuario?->nombre,
            'hora' => $this->creado_en->format('d/m H:i'),
            'leido' => $this->leido_en !== null,
        ];
    }
}
