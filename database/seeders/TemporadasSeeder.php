<?php

namespace Database\Seeders;

use App\Models\Temporada;
use Illuminate\Database\Seeder;

/** Temporadas típicas; se pueden ajustar o desactivar desde el panel. */
class TemporadasSeeder extends Seeder
{
    public function run(): void
    {
        $anio = now()->year;
        $temporadas = [
            ['san-valentin', 'San Valentín', '💝', "$anio-01-25", "$anio-02-14"],
            ['dia-de-las-madres', 'Día de las Madres', '🌷', "$anio-04-25", "$anio-05-10"],
            ['dia-del-padre', 'Día del Padre', '👔', "$anio-06-01", "$anio-06-21"],
            ['dia-de-muertos', 'Día de Muertos', '💀', "$anio-10-15", "$anio-11-02"],
            ['navidad', 'Navidad', '🎄', "$anio-12-01", "$anio-12-25"],
            ['dia-de-reyes', 'Día de Reyes', '👑', "$anio-12-26", ($anio + 1).'-01-06'],
        ];

        foreach ($temporadas as [$slug, $nombre, $emoji, $inicia, $termina]) {
            Temporada::firstOrCreate(['slug' => $slug], [
                'nombre' => $nombre, 'emoji' => $emoji, 'inicia' => $inicia, 'termina' => $termina,
                'repetir_anual' => true, 'modo' => 'auto',
            ]);
        }
    }
}
