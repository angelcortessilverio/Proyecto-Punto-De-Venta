<?php

namespace App\Models;

use Illuminate\Support\Facades\Auth;

class Sucursal extends Modelo
{
    protected $table = 'sucursales';
    protected $casts = ['activa' => 'boolean'];

    /** Sucursal principal: la primera activa (hoy hay una sola: San Pablo). */
    public static function principal(): ?self
    {
        return static::where('activa', true)->orderBy('id')->first() ?? static::orderBy('id')->first();
    }

    /** Sucursal de quien está operando el panel; si no hay sesión (tienda en línea, consola), la principal. */
    public static function actualId(): ?int
    {
        return Auth::guard('web')->user()?->sucursal_id ?? static::principal()?->id;
    }
}
