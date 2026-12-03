<?php

namespace Database\Seeders;

use App\Models\ConfiguracionSitio;
use App\Models\Rol;
use App\Models\UnidadMedida;
use App\Models\Usuario;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DatabaseSeeder extends Seeder
{
    /**
     * Datos iniciales: roles, unidades de medida, configuración del sitio
     * y el usuario administrador (usuario y contraseña en .env).
     */
    public function run(): void
    {
        $roles = [
            [Rol::EMPLEADO, 'Empleado', 'Cobra, surte y cierra pedidos; ajusta stock solo escaneando.'],
            [Rol::ENCARGADO, 'Encargado', 'Todo lo del empleado y autoriza el corte de caja.'],
            [Rol::DUENO, 'Dueño', 'Todo lo del encargado y modifica inventario sin escanear.'],
            [Rol::ADMINISTRADOR, 'Administrador', 'Acceso total y personalización del sitio.'],
        ];
        foreach ($roles as [$nivel, $nombre, $desc]) {
            DB::table('roles')->updateOrInsert(['nivel' => $nivel], ['id' => $nivel, 'nombre' => $nombre, 'descripcion' => $desc]);
        }

        foreach ([['Pieza', 'PZ'], ['Caja', 'CJ'], ['Bolsa', 'BLS'], ['Paquete', 'PAQ'], ['Kilogramo', 'KG']] as [$nombre, $abr]) {
            UnidadMedida::firstOrCreate(['abreviatura' => $abr], ['nombre' => $nombre]);
        }

        $config = [
            ['nombre_tienda', 'El Ofertón', 'texto'],
            ['color_primario', '#E91E63', 'color'],
            ['color_secundario', '#FFC107', 'color'],
            ['logo', null, 'imagen'],
            ['telefono', null, 'texto'],
            ['direccion', null, 'texto'],
            ['horario', null, 'texto'],
        ];
        foreach ($config as [$clave, $valor, $tipo]) {
            ConfiguracionSitio::firstOrCreate(['clave' => $clave], ['valor' => $valor, 'tipo' => $tipo]);
        }

        $this->call(SucursalesSeeder::class);
        $this->call(TemporadasSeeder::class);

        $password = env('ADMIN_PASSWORD');
        if ($password && ! Usuario::where('usuario', env('ADMIN_USUARIO', 'admin'))->exists()) {
            Usuario::create([
                'rol_id' => Rol::ADMINISTRADOR,
                'nombre' => 'Administrador',
                'usuario' => env('ADMIN_USUARIO', 'admin'),
                'password' => $password,
            ]);
        }
    }
}
