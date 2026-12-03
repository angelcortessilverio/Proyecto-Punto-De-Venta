<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Rol extends Model
{
    const EMPLEADO = 1;
    const ENCARGADO = 2;
    const DUENO = 3;
    const ADMINISTRADOR = 4;

    protected $table = 'roles';
    public $timestamps = false;
    protected $guarded = ['id'];

    public function usuarios(): HasMany
    {
        return $this->hasMany(Usuario::class);
    }
}
