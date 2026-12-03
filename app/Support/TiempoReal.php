<?php

namespace App\Support;

use App\Events\AvisoTiempoReal;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Envía avisos por sockets (Laravel Reverb). Si el servidor de sockets no está
 * corriendo, no pasa nada: la venta o el pedido se guardan igual y las pantallas
 * siguen enterándose por la consulta periódica.
 *
 * Importante para la velocidad: si Reverb no responde, se deja de intentar durante
 * unos segundos para no hacer esperar a nadie en cada guardado.
 */
class TiempoReal
{
    /** Segundos que se omiten los avisos después de un fallo. */
    const PAUSA_SEGUNDOS = 60;

    public static function panel(string $tipo, array $datos = []): void
    {
        static::enviar('panel', $tipo, $datos);
    }

    public static function cliente(?int $clienteId, string $tipo, array $datos = []): void
    {
        if ($clienteId) {
            static::enviar("cliente.{$clienteId}", $tipo, $datos);
        }
    }

    private static function enviar(string $canal, string $tipo, array $datos): void
    {
        if (static::caido()) {
            return;
        }

        // Se manda cuando la transacción termina bien (si la hay), para no avisar de algo que no se guardó.
        DB::afterCommit(function () use ($canal, $tipo, $datos) {
            if (static::caido()) {
                return;
            }
            // En local, comprobar el puerto es mucho más rápido que esperar el fallo de la petición HTTP
            // (en Windows un puerto cerrado tarda 1–2 s en rechazar la conexión).
            if (! static::alcanzable()) {
                Cache::store('file')->put('tiempo_real_caido', true, static::PAUSA_SEGUNDOS);

                return;
            }
            try {
                broadcast(new AvisoTiempoReal($canal, $tipo, $datos));
            } catch (Throwable $e) {
                Cache::store('file')->put('tiempo_real_caido', true, static::PAUSA_SEGUNDOS);
                Log::debug('Tiempo real no disponible (se reintenta en '.static::PAUSA_SEGUNDOS.' s): '.substr($e->getMessage(), 0, 160));
            }
        });
    }

    /** ¿Responde Reverb? Solo se prueba el puerto cuando está en esta misma computadora. */
    private static function alcanzable(): bool
    {
        if (app()->runningUnitTests()) {
            return true;
        }

        $opciones = config('broadcasting.connections.reverb.options', []);
        $host = $opciones['host'] ?? null;
        if (! in_array($host, ['127.0.0.1', 'localhost', '::1'], true)) {
            return true; // servidor remoto: se confía en los tiempos de espera cortos
        }

        $socket = @fsockopen('127.0.0.1', (int) ($opciones['port'] ?? 8080), $errno, $error, 0.2);
        if ($socket === false) {
            return false;
        }
        fclose($socket);

        return true;
    }

    private static function caido(): bool
    {
        if (app()->runningUnitTests()) {
            return false;
        }

        return (bool) Cache::store('file')->get('tiempo_real_caido', false);
    }
}
