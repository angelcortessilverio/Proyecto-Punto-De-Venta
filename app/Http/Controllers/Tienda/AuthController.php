<?php

namespace App\Http\Controllers\Tienda;

use App\Http\Controllers\Controller;
use App\Models\Cliente;
use App\Support\BloqueoLogin;
use App\Support\Contrasenas;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AuthController extends Controller
{
    public function loginForm()
    {
        return view('tienda.auth.login');
    }

    public function login(Request $request)
    {
        $datos = $request->validate([
            'correo' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $bloqueo = new BloqueoLogin('cliente', $datos['correo']);
        if ($bloqueo->bloqueado()) {
            return back()->withErrors(['correo' => $bloqueo->mensaje()])->onlyInput('correo');
        }

        if (! Auth::guard('cliente')->attempt(['correo' => $datos['correo'], 'password' => $datos['password'], 'activo' => true], $request->boolean('recordar'))) {
            $bloqueo->fallo();

            return back()->withErrors(['correo' => $bloqueo->bloqueado() ? $bloqueo->mensaje() : 'Correo o contraseña incorrectos.'])->onlyInput('correo');
        }
        $bloqueo->exito();
        $request->session()->regenerate();

        return redirect()->intended(route('tienda.inicio'));
    }

    public function registroForm()
    {
        return view('tienda.auth.registro');
    }

    public function registro(Request $request)
    {
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:120'],
            'telefono' => ['required', 'string', 'max:20'],
            'correo' => ['required', 'email', 'max:150', 'unique:clientes,correo'],
            'password' => ['required', 'confirmed', Contrasenas::cliente()],
        ], ['correo.unique' => 'Ya hay una cuenta con ese correo. Inicia sesión.']);

        $cliente = Cliente::create($datos);
        Auth::guard('cliente')->login($cliente);
        $request->session()->regenerate();

        return redirect()->intended(route('tienda.inicio'))->with('ok', "¡Bienvenido, {$cliente->nombre}!");
    }

    public function logout(Request $request)
    {
        Auth::guard('cliente')->logout();
        $request->session()->regenerateToken();

        return redirect()->route('tienda.inicio');
    }
}
