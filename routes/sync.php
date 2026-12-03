<?php

use App\Services\Sincronizacion;
use App\Services\VigilanteSincronizacion;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schedule;

/*
 * Sincronización de la PC de escritorio con la web:
 *  1) SUBE lo nuevo de la PC (ventas, cortes, inventario, catálogo, pedidos atendidos, chat...). La PC manda.
 *  2) BAJA lo nuevo de la web (clientes, pedidos en línea, pedidos especiales, mensajes del chat).
 * No hace nada si no está configurado o no hay internet.
 */
Artisan::command('sync:ronda {--desde-cero : Vuelve a enviar y pedir todo}', function (Sincronizacion $sync) {
    $url = rtrim((string) config('sync.url'), '/');
    $token = (string) config('sync.token');
    if ($url === '' || $token === '') {
        return $this->comment('Sincronización sin configurar (SYNC_URL y SYNC_TOKEN).');
    }
    $http = fn () => Http::withToken($token)->acceptJson()->connectTimeout(5)->timeout(30);
    $leer = fn (string $k) => DB::table('sync_estado')->where('clave', $k)->value('valor');
    $guardar = fn (string $k, string $v) => DB::table('sync_estado')
        ->upsert([['clave' => $k, 'valor' => $v, 'actualizado_en' => now()]], ['clave'], ['valor', 'actualizado_en']);
    $cero = (bool) $this->option('desde-cero');
    // Resultado de la última ronda: lo muestra el panel («Sincronizado hace 3 min» o por qué falló).
    $registrar = fn (bool $ok, string $mensaje) => $guardar('sync_ultimo', json_encode(['ok' => $ok, 'mensaje' => $mensaje, 'hora' => now()->toDateTimeString()], JSON_UNESCAPED_UNICODE));

    try {
        $ping = $http()->get("$url/api/sync/estado");
    } catch (Throwable $e) {
        $registrar(false, 'Sin conexión con la web (se reintenta solo).');

        $this->comment('Sin conexión con la web; se reintenta luego.');

        return 2;
    }
    if (! $ping->successful()) {
        $registrar(false, $ping->status() === 401
            ? 'La clave de sincronización (sync_token) no coincide con la de la web.'
            : 'La web respondió '.$ping->status().' '.$ping->json('error', ''));
        $this->error('La web respondió '.$ping->status().': '.$ping->json('error', ''));

        return 3;
    }

    // ¿La web tiene una versión más nueva del programa? Se avisa en el panel; se instala al volver a abrir la app.
    $versionWeb = $ping->json('instalador');
    $versionLocal = trim((string) @file_get_contents(base_path('VERSION')));
    if ($versionWeb && $versionLocal && version_compare($versionWeb, $versionLocal, '>')) {
        $guardar('actualizacion_disponible', $versionWeb);
    } else {
        DB::table('sync_estado')->where('clave', 'actualizacion_disponible')->delete();
    }

    $comprobar = function ($resp, string $tabla) {
        if (! in_array($resp->status(), [200, 207], true)) {
            throw new RuntimeException("$tabla: la web respondió ".$resp->status().' '.substr($resp->body(), 0, 300));
        }

        return $resp;
    };
    $enviar = function (string $tabla, array $filas) use ($http, $url, $comprobar) {
        $resp = $comprobar($http()->post("$url/api/sync/subir", ['tabla' => $tabla, 'filas' => $filas]), $tabla);
        foreach ($resp->json('errores', []) as $e) {
            $this->warn("  $e");
        }
    };

    $subidos = 0;
    $bajados = 0;
    try {
        // ───── 1) Subir ─────
        $idsPadre = [];
        foreach (Sincronizacion::TABLAS as $tabla => $def) {
            if (isset($def['hijo_de'])) {
                foreach (array_chunk($idsPadre[$def['hijo_de'][0]] ?? [], 100) as $lote) {
                    foreach (array_chunk($sync->hijos($tabla, $lote), 300) as $filas) {
                        $enviar($tabla, $filas);
                        $subidos += count($filas);
                    }
                }
                continue;
            }
            $cursor = $cero ? null : $leer("cursor:$tabla");
            $despues = null;
            do {
                [$filas, $llave, $ids] = $sync->pagina($tabla, $cursor, $despues);
                if (! $filas) {
                    break;
                }
                $enviar($tabla, $filas);
                $subidos += count($filas);
                $despues = $llave;
                if ($llave) {
                    $guardar("cursor:$tabla", $llave[0].'|'.$llave[1]);
                }
                $idsPadre[$tabla] = array_merge($idsPadre[$tabla] ?? [], $ids);
            } while ($llave && count($filas) >= 300);
        }

        // ───── 2) Bajar ─────
        $idsBajados = [];
        foreach (Sincronizacion::TABLAS as $tabla => $def) {
            if (empty($def['bajada'])) {
                continue;
            }
            if (isset($def['hijo_de'])) {
                foreach (array_chunk($idsBajados[$def['hijo_de'][0]] ?? [], 100) as $lote) {
                    $filas = $comprobar($http()->post("$url/api/sync/bajar-hijos", ['tabla' => $tabla, 'ids' => $lote]), $tabla)->json('filas', []);
                    $r = $sync->importar($tabla, $filas);
                    foreach ($r['errores'] as $e) {
                        $this->warn("  $e");
                    }
                    $bajados += count($filas);
                }
                continue;
            }
            $cursor = $cero ? null : $leer("bajada:$tabla");
            $despues = null;
            do {
                $q = array_filter(['tabla' => $tabla, 'cursor' => $cursor, 'despues' => $despues]);
                $resp = $comprobar($http()->get("$url/api/sync/bajar", $q), $tabla);
                $filas = $resp->json('filas', []);
                if (! $filas) {
                    break;
                }
                $r = $sync->importar($tabla, $filas);
                foreach ($r['errores'] as $e) {
                    $this->warn("  $e");
                }
                $bajados += count($filas);
                $despues = $resp->json('llave');
                $guardar("bajada:$tabla", $despues[0].'|'.$despues[1]);
                $idsBajados[$tabla] = array_merge($idsBajados[$tabla] ?? [], $resp->json('ids', []));
            } while (count($filas) >= 300);
        }

        // ───── 3) Fotos: lo que falta de un lado se copia del otro (máx. 40 por ronda; nada se borra ni se pisa) ─────
        $disco = Illuminate\Support\Facades\Storage::disk('publico');
        $aqui = app(App\Services\SincronizacionArchivos::class)->listar();
        $alla = $comprobar($http()->get("$url/api/sync/archivos"), 'archivos')->json('archivos', []);
        $n = 0;
        foreach (array_diff_key($aqui, $alla) as $ruta => $tam) {
            if ($n++ >= 40) {
                break;
            }
            $comprobar($http()->attach('archivo', $disco->get($ruta), basename($ruta))->post("$url/api/sync/archivo", ['ruta' => $ruta]), $ruta);
            $subidos++;
        }
        foreach (array_diff_key($alla, $aqui) as $ruta => $tam) {
            if ($n++ >= 40) {
                break;
            }
            $resp = $http()->get("$url/api/sync/archivo", ['ruta' => $ruta]);
            if ($resp->successful() && App\Services\SincronizacionArchivos::rutaValida($ruta)) {
                $disco->put($ruta, $resp->body());
                $bajados++;
            }
        }
    } catch (Throwable $e) {
        $registrar(false, 'Error al sincronizar: '.substr($e->getMessage(), 0, 200));
        $this->error($e->getMessage());

        return 1;
    }
    $guardar('ultima_sync', now()->toDateTimeString());
    $registrar(true, "Sincronizado: $subidos enviados, $bajados recibidos.");
    $this->info("Sincronizado: $subidos enviados, $bajados recibidos.");
})->purpose('Una ronda de sincronización (uso interno: usa sync:web)');

/*
 * sync:web = una ronda protegida con candado (nunca dos a la vez, aunque el vigilante, el programador y el botón
 * del panel coincidan). Códigos de salida: 0 bien · 2 sin internet · 3 la web rechaza (clave mala) · 1 error.
 */
Artisan::command('sync:web {--desde-cero : Vuelve a enviar y pedir todo}', function () {
    $candado = Cache::lock('sync-web', 900);
    if (! $candado->get()) {
        return $this->comment('Ya hay una sincronización en curso.');
    }
    $antes = VigilanteSincronizacion::$sincronizando;
    VigilanteSincronizacion::$sincronizando = true;     // lo que la propia sincronización guarda no cuenta como "cambio pendiente"
    try {
        return $this->call('sync:ronda', ['--desde-cero' => $this->option('desde-cero')]);
    } finally {
        VigilanteSincronizacion::$sincronizando = $antes;
        $candado->release();
    }
})->purpose('Sincroniza la PC con la web (sube ventas/inventario/catálogo y baja pedidos en línea, clientes y chat)');

/*
 * Vigilante (lo arranca la app de escritorio): sincroniza en cuanto hay cambios, revisa la web cada pocos minutos
 * y se pausa solo cuando no hay internet. Ver App\Services\VigilanteSincronizacion.
 */
Artisan::command('sync:vigilar {--una-vez : Un solo paso (para pruebas)}', function (VigilanteSincronizacion $vigilante) {
    DB::connection()->disableQueryLog();
    do {
        try {
            $vigilante->tick();
        } catch (Throwable $e) {
            report($e);
            sleep(10);
        }
        if ($this->option('una-vez')) {
            break;
        }
        sleep(3);
        gc_collect_cycles();
    } while (true);
})->purpose('Sincroniza automáticamente al haber cambios y se pausa sin internet');

// Compatibilidad con la etapa anterior.
Artisan::command('sync:subir {--desde-cero}', fn () => $this->call('sync:web', ['--desde-cero' => $this->option('desde-cero')]))
    ->purpose('Alias de sync:web');

Schedule::command('sync:web')->everyTenMinutes()->withoutOverlapping()
    ->when(fn () => config('sync.url') && config('sync.token'));
