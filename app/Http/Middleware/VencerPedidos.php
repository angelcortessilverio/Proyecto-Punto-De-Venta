<?php

namespace App\Http\Middleware;

use App\Services\Pedidos;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * Vence los pedidos atrasados como máximo una vez por minuto, al llegar cualquier visita.
 * Así no hace falta programar una tarea en Windows (aunque también existe `pedidos:vencer`).
 */
class VencerPedidos
{
    public function __construct(private Pedidos $pedidos) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (Cache::add('pedidos:vencer', true, 60)) {
            $this->pedidos->vencerAtrasados();
        }

        return $next($request);
    }
}
