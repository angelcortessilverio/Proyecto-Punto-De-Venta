<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Support\BloqueoLogin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AuthController extends Controller
{
    public function form()
    {
        return view('panel.auth.login');
    }

    public function login(Request $request)
    {
        $datos = $request->validate([
            'usuario' => ['required', 'string'],
            'password' => ['required', 'string'],
        ]);

        $bloqueo = new BloqueoLogin('panel', $datos['usuario']);
        if ($bloqueo->bloqueado()) {
            return back()->withErrors(['usuario' => $bloqueo->mensaje()])->onlyInput('usuario');
        }

        // Sin "recordarme": el panel debe cerrarse por inactividad.
        $ok = Auth::guard('web')->attempt(
            ['usuario' => $datos['usuario'], 'password' => $datos['password'], 'activo' => true],
        );

        if (! $ok) {
            $bloqueo->fallo();

            return back()->withErrors(['usuario' => $bloqueo->bloqueado() ? $bloqueo->mensaje() : 'Usuario o contraseña incorrectos.'])->onlyInput('usuario');
        }

        $bloqueo->exito();
        $request->session()->regenerate();
        $request->session()->put('panel_ultima_actividad', now()->timestamp);

        return redirect()->intended(route('panel.inicio'));
    }

    public function logout(Request $request)
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('panel.login');
    }
}
