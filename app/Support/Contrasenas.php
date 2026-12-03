<?php

namespace App\Support;

use Illuminate\Validation\Rules\Password;

/** Reglas de contraseña. */
class Contrasenas
{
    /** Personal de la tienda: mínimo 10 caracteres, con letras y números. */
    public static function personal(): Password
    {
        return Password::min(10)->letters()->numbers();
    }

    /** Clientes de la tienda en línea. */
    public static function cliente(): Password
    {
        return Password::min(8);
    }
}
