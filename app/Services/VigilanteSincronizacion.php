<?php

namespace App\Services;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/**
 * Decide CUÁNDO sincronizar la PC de escritorio con la web:
 *  - En cuanto algo cambia en el escritorio (se marca "cambios pendientes") y pasan unos segundos sin más cambios.
 *  - Aunque no haya cambios, cada tantos minutos, para bajar pedidos en línea y mensajes del chat.
 *  - Si no hay internet (o la web falla), pausa con reintentos cada vez más espaciados y se reanuda sola al volver.
 *  - Mientras se hace el corte de caja no sincroniza (para no mandar un corte a medias); al cerrarlo sincroniza de inmediato.
 * El comando `sync:vigilar` llama a tick() en un ciclo; todo el estado vive en la tabla sync_estado.
 */
class VigilanteSincronizacion
{
    /** Segundos sin cambios nuevos antes de sincronizar (junta varios cambios seguidos en un solo envío). */
    public const ESPERA_CAMBIOS = 3;

    /** true mientras corre una sincronización en este proceso: los cambios que ella misma guarda no cuentan como pendientes. */
    public static bool $sincronizando = false;

    private static int $ultimaMarca = 0;

    // ─────────────── Detección de cambios ───────────────

    /** Se llama por cada consulta SQL; marca pendiente si es una escritura en una tabla que se sincroniza. */
    public static function alConsultar(string $sql): void
    {
        if (self::$sincronizando || ! config('sync.url') || ! config('sync.token')) {
            return;
        }
        if (! preg_match('/^\s*(?:insert\s+(?:or\s+\w+\s+)?into|replace\s+into|update|delete\s+from)\s+[`"\[]?(\w+)/i', $sql, $m)) {
            return;
        }
        if (! array_key_exists($m[1], Sincronizacion::TABLAS)) {
            return;
        }
        self::marcarCambio();
    }

    public static function marcarCambio(): void
    {
        $ahora = now()->timestamp;
        if ($ahora === self::$ultimaMarca) {          // a lo más una escritura por segundo
            return;
        }
        self::$ultimaMarca = $ahora;
        self::poner('cambios_pendientes', (string) $ahora);
    }

    /** Olvida la marca de «ya anoté este segundo» (al limpiar lo pendiente y en las pruebas). */
    public static function reiniciar(): void
    {
        self::$ultimaMarca = 0;
    }

    public static function hayPendientes(): bool
    {
        return (bool) self::leer('cambios_pendientes');
    }

    // ─────────────── Decisión ───────────────

    /** Un paso del ciclo. Devuelve: nada | sincronizado | sin_internet | error | en_corte. */
    public function tick(): string
    {
        if (! config('sync.url') || ! config('sync.token')) {
            return 'nada';
        }
        $ahora = now()->timestamp;
        if ((int) self::leer('pausa_hasta') > $ahora) {
            return 'nada';
        }

        $pendiente = (int) self::leer('cambios_pendientes');
        $ultimaRonda = (int) self::leer('ultima_ronda');
        $cadaSeg = max(1, min(30, (int) config('sync.cada_minutos', 2))) * 60;
        $hayCambios = $pendiente > 0 && ($ahora - $pendiente) >= self::ESPERA_CAMBIOS;
        $tocaRevisar = ($ahora - $ultimaRonda) >= $cadaSeg;
        if (! $hayCambios && ! $tocaRevisar) {
            return 'nada';
        }

        // Corte de caja en curso: se espera. Al cerrarse, la caja vuelve a quedar sin corte abierto y se sincroniza.
        if ($this->corteEnCurso()) {
            return 'en_corte';
        }

        self::poner('ultima_ronda', (string) $ahora);
        $codigo = Artisan::call('sync:web');

        if ($codigo === 0) {
            self::poner('fallos', '0');
            self::quitar('pausa_hasta');
            // Si no hubo cambios nuevos durante la ronda, ya no queda nada pendiente.
            if ((int) self::leer('cambios_pendientes') <= $ahora) {
                self::quitar('cambios_pendientes');
                self::reiniciar();
            }

            return 'sincronizado';
        }

        $fallos = (int) self::leer('fallos') + 1;
        self::poner('fallos', (string) $fallos);
        // Sin internet: 10 s, 20 s, 40 s... hasta 5 min. Otros errores (clave mala, web caída): 30 s hasta 10 min.
        $pausa = $codigo === 2
            ? min(300, 10 * (2 ** min($fallos - 1, 5)))
            : min(600, 30 * (2 ** min($fallos - 1, 5)));
        self::poner('pausa_hasta', (string) ($ahora + $pausa));

        return $codigo === 2 ? 'sin_internet' : 'error';
    }

    /** Hay una solicitud de corte de caja pendiente de autorizar (el empleado ya contó y espera al encargado). */
    private function corteEnCurso(): bool
    {
        return DB::table('solicitudes_corte')->where('estado', 'pendiente')->exists();
    }

    // ─────────────── Estado ───────────────

    private static function leer(string $clave): ?string
    {
        return DB::table('sync_estado')->where('clave', $clave)->value('valor');
    }

    private static function poner(string $clave, string $valor): void
    {
        DB::table('sync_estado')->upsert([['clave' => $clave, 'valor' => $valor, 'actualizado_en' => now()]], ['clave'], ['valor', 'actualizado_en']);
    }

    private static function quitar(string $clave): void
    {
        DB::table('sync_estado')->where('clave', $clave)->delete();
    }
}
