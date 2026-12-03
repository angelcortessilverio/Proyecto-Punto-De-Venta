<?php

namespace App\Support;

use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Bloquea una cuenta tras varios intentos fallidos, sin importar desde qué equipo se intente.
 * (Además, las rutas de login tienen un límite por IP.)
 */
class BloqueoLogin
{
    const INTENTOS = 5;
    const MINUTOS = 15;

    private string $clave;

    public function __construct(string $tipo, string $cuenta)
    {
        $this->clave = "login:{$tipo}:".Str::lower(trim($cuenta));
    }

    public function bloqueado(): bool
    {
        return RateLimiter::tooManyAttempts($this->clave, self::INTENTOS);
    }

    public function mensaje(): string
    {
        $min = max(1, (int) ceil(RateLimiter::availableIn($this->clave) / 60));

        return "Demasiados intentos fallidos. Esta cuenta está bloqueada {$min} minuto(s).";
    }

    public function fallo(): void
    {
        RateLimiter::hit($this->clave, self::MINUTOS * 60);
    }

    public function exito(): void
    {
        RateLimiter::clear($this->clave);
    }
}
