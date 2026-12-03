<?php

namespace Database\Seeders;

use App\Models\Sucursal;
use Illuminate\Database\Seeder;

class SucursalesSeeder extends Seeder
{
    /** Sucursal inicial (la migración también la crea; esto la repone en instalaciones nuevas). */
    public function run(): void
    {
        Sucursal::firstOrCreate(['codigo' => 'SPB'], ['nombre' => 'San Pablo', 'activa' => true]);
    }
}
