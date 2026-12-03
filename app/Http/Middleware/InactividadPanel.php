<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Cierra la sesión del panel tras N minutos sin uso (PANEL_INACTIVIDAD_MIN, 30 por defecto). */
class InactividadPanel
{
    public function handle(Request $request, Closure $next): Response
    {
        if (Auth::guard('web')->check()) {
            $limite = config('app.panel_inactividad_min') * 60;
            $ultima = $request->session()->get('panel_ultima_actividad');

            if ($ultima && now()->timestamp - $ultima > $limite) {
                Auth::guard('web')->logout();
                $request->session()->forget('panel_ultima_actividad');
                $request->session()->regenerateToken();

                return $request->expectsJson()
                    ? response()->json(['message' => 'Tu sesión se cerró por inactividad. Vuelve a entrar.'], 401)
                    : redirect()->route('panel.login')->withErrors(['usuario' => 'Tu sesión se cerró por inactividad. Vuelve a entrar.']);
            }

            // Las consultas automáticas (chat, avisos) no cuentan como uso del panel.
            if (! $request->headers->has('X-Sondeo')) {
                $request->session()->put('panel_ultima_actividad', now()->timestamp);
            }
        }

        return $next($request);
    }
}
