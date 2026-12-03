<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class Usuario extends Authenticatable
{
    use Auditable, Notifiable, \App\Models\Concerns\PorSucursal, \App\Models\Concerns\ConUuid;

    const CREATED_AT = 'creado_en';
    const UPDATED_AT = 'modificado_en';

    protected $table = 'usuarios';
    protected $guarded = ['id'];
    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'activo' => 'boolean',
        ];
    }

    public function rol(): BelongsTo
    {
        return $this->belongsTo(Rol::class);
    }

    /** ¿Tiene al menos el nivel indicado? (empleado 1 … administrador 4) */
    public function tieneNivel(int $nivel): bool
    {
        return ($this->rol?->nivel ?? 0) >= $nivel;
    }
}
