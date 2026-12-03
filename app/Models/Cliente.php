<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;

class Cliente extends Authenticatable
{
    use Auditable, \Illuminate\Notifications\Notifiable, \App\Models\Concerns\ConUuid;

    const CREATED_AT = 'creado_en';
    const UPDATED_AT = 'modificado_en';

    protected $table = 'clientes';
    protected $guarded = ['id'];
    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'activo' => 'boolean',
        ];
    }

    /** La columna de correo se llama "correo". */
    public function getEmailForPasswordReset(): string
    {
        return $this->correo;
    }

    public function routeNotificationForMail(): string
    {
        return $this->correo;
    }

    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new \App\Notifications\RestablecerContrasena($token));
    }

    public function pedidos(): HasMany
    {
        return $this->hasMany(Pedido::class);
    }
}
