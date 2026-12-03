<?php

namespace App\Models;

class ConfiguracionSitio extends Modelo
{
    protected $table = 'configuracion_sitio';

    /** Nombre del negocio: el que se cambia en Panel → Sitio ("Nombre de la tienda"); si no hay, APP_NAME. */
    public static function nombre(): string
    {
        return (string) (static::valor('nombre_tienda') ?: config('app.name'));
    }

    public static function valor(string $clave, $defecto = null)
    {
        return static::where('clave', $clave)->value('valor') ?? $defecto;
    }
}
