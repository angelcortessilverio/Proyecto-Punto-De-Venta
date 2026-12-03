<?php

namespace App\Http\Controllers\Tienda;

use App\Http\Controllers\Controller;
use App\Models\Cliente;
use App\Support\Contrasenas;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;

/** "¿Olvidaste tu contraseña?" para clientes de la tienda. */
class ContrasenaController extends Controller
{
    public function pedir()
    {
        return view('tienda.auth.olvide');
    }

    public function enviar(Request $request)
    {
        $correo = $request->validate(['correo' => ['required', 'email']])['correo'];

        // Siempre la misma respuesta, exista o no la cuenta (no revela qué correos están registrados).
        Password::broker('clientes')->sendResetLink(['correo' => $correo]);

        return back()->with('ok', 'Si ese correo tiene cuenta, te enviamos un enlace para crear una nueva contraseña. Revisa también tu carpeta de spam.');
    }

    public function form(Request $request, string $token)
    {
        return view('tienda.auth.restablecer', ['token' => $token, 'correo' => $request->query('correo')]);
    }

    public function guardar(Request $request)
    {
        $datos = $request->validate([
            'token' => ['required'],
            'correo' => ['required', 'email'],
            'password' => ['required', 'confirmed', Contrasenas::cliente()],
        ]);

        $estado = Password::broker('clientes')->reset(
            ['correo' => $datos['correo'], 'password' => $datos['password'], 'password_confirmation' => $request->input('password_confirmation'), 'token' => $datos['token']],
            function (Cliente $cliente, string $password) {
                $cliente->forceFill(['password' => $password])->setRememberToken(\Illuminate\Support\Str::random(60));
                $cliente->save();
            }
        );

        if ($estado !== Password::PASSWORD_RESET) {
            return back()->withInput($request->only('correo'))
                ->withErrors(['correo' => 'El enlace ya no es válido o venció. Pide uno nuevo.']);
        }

        return redirect()->route('tienda.login')->with('ok', 'Listo, ya puedes entrar con tu nueva contraseña.');
    }
}
