<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Modelo base para tablas con columnas de auditoría
 * (creado_por, creado_en, modificado_por, modificado_en).
 */
abstract class Modelo extends Model
{
    use Auditable;

    const CREATED_AT = 'creado_en';
    const UPDATED_AT = 'modificado_en';

    protected $guarded = ['id'];

    public function creador(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'creado_por');
    }

    public function modificador(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'modificado_por');
    }
}
