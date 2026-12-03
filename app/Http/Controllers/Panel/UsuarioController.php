<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Models\Rol;
use App\Models\Usuario;
use App\Support\Contrasenas;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Usuarios del panel. El dueño administra empleados, encargados y dueños;
 * solo el administrador puede crear o tocar administradores.
 */
class UsuarioController extends Controller
{
    public function index(Request $request)
    {
        return view('panel.usuarios.index', [
            'usuarios' => Usuario::with('rol')->orderByDesc('activo')->orderBy('nombre')->get(),
        ]);
    }

    public function create(Request $request)
    {
        return view('panel.usuarios.form', ['usuario' => new Usuario(['activo' => true]), 'roles' => $this->rolesPermitidos($request)]);
    }

    public function store(Request $request)
    {
        $datos = $this->validar($request);
        Usuario::create($datos);

        return redirect()->route('panel.usuarios.index')->with('ok', "Usuario {$datos['usuario']} creado.");
    }

    public function edit(Request $request, Usuario $usuario)
    {
        $this->puedeTocar($request, $usuario);

        return view('panel.usuarios.form', ['usuario' => $usuario, 'roles' => $this->rolesPermitidos($request)]);
    }

    public function update(Request $request, Usuario $usuario)
    {
        $this->puedeTocar($request, $usuario);
        $datos = $this->validar($request, $usuario);

        if ($usuario->is($request->user())) {
            // Nadie se quita a sí mismo el acceso ni baja su propio rol.
            $datos['activo'] = true;
            $datos['rol_id'] = $usuario->rol_id;
        }
        if (empty($datos['password'])) {
            unset($datos['password']);
        }
        $usuario->update($datos);

        return redirect()->route('panel.usuarios.index')->with('ok', "Usuario {$usuario->usuario} actualizado.");
    }

    private function validar(Request $request, ?Usuario $usuario = null): array
    {
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:120'],
            'usuario' => ['required', 'alpha_dash', 'max:50', Rule::unique('usuarios')->ignore($usuario?->id)],
            'correo' => ['nullable', 'email', 'max:150', Rule::unique('usuarios')->ignore($usuario?->id)],
            'rol_id' => ['required', Rule::in($this->rolesPermitidos($request)->pluck('id'))],
            'password' => [$usuario ? 'nullable' : 'required', 'confirmed', Contrasenas::personal()],
        ], ['usuario.alpha_dash' => 'El usuario solo puede tener letras, números, guiones y guion bajo (sin espacios).']);
        $datos['activo'] = $request->boolean('activo');

        return $datos;
    }

    private function rolesPermitidos(Request $request)
    {
        return Rol::when(! $request->user()->tieneNivel(Rol::ADMINISTRADOR), fn ($q) => $q->where('nivel', '<', Rol::ADMINISTRADOR))
            ->orderBy('nivel')->get();
    }

    private function puedeTocar(Request $request, Usuario $usuario): void
    {
        abort_if($usuario->rol->nivel >= Rol::ADMINISTRADOR && ! $request->user()->tieneNivel(Rol::ADMINISTRADOR), 403,
            'Solo el administrador puede modificar a otro administrador.');
    }
}
