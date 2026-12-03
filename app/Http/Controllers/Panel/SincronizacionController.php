<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/** Estado de la sincronización con la web y botón «Sincronizar ahora» (solo en la PC de escritorio). */
class SincronizacionController extends Controller
{
    /** @return array{ok:bool,mensaje:string,hora:?\Carbon\Carbon,pendiente:bool}|null */
    public static function estado(): ?array
    {
        if (! config('sync.url') || ! config('sync.token')) {
            return null;
        }
        $json = json_decode((string) DB::table('sync_estado')->where('clave', 'sync_ultimo')->value('valor'), true);
        if (! $json) {
            return ['ok' => false, 'mensaje' => 'Aún no ha sincronizado.', 'hora' => null, 'pendiente' => \App\Services\VigilanteSincronizacion::hayPendientes(), 'actualizacion' => self::actualizacion()];
        }

        return ['ok' => (bool) $json['ok'], 'mensaje' => (string) $json['mensaje'], 'hora' => \Carbon\Carbon::parse($json['hora']), 'pendiente' => \App\Services\VigilanteSincronizacion::hayPendientes(), 'actualizacion' => self::actualizacion()];
    }

    private static function actualizacion(): ?string
    {
        return DB::table('sync_estado')->where('clave', 'actualizacion_disponible')->value('valor');
    }

    public function ahora()
    {
        abort_unless(config('sync.url') && config('sync.token'), 404);
        @set_time_limit(180);
        Artisan::call('sync:web');
        $e = self::estado();

        return back()->with($e && $e['ok'] ? 'ok' : 'error', $e['mensaje'] ?? 'No se pudo sincronizar.');
    }
}
