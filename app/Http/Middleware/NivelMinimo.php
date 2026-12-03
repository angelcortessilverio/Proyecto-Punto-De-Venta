<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Uso en rutas: ->middleware('nivel:3')
 * 1 empleado, 2 encargado, 3 dueño, 4 administrador.
 */
class NivelMinimo
{
    public function handle(Request $request, Closure $next, int $nivel): Response
    {
        $usuario = $request->user('web');

        if (! $usuario || ! $usuario->tieneNivel($nivel)) {
            abort(403, 'Tu rol no tiene permiso para esta sección.');
        }

        return $next($request);
    }
}
