<?php

use App\Models\Usuario;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

use function Laravel\Prompts\password;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('pedidos:vencer', function (\App\Services\Pedidos $pedidos) {
    $this->info('Pedidos vencidos: '.$pedidos->vencerAtrasados());
})->purpose('Vence los pedidos con más de 24 horas y libera su stock');

\Illuminate\Support\Facades\Schedule::command('pedidos:vencer')->everyMinute();

require __DIR__.'/sync.php';

Artisan::command('usuario:password {usuario=admin}', function (string $usuario) {
    $u = Usuario::where('usuario', $usuario)->first();
    if (! $u) {
        return $this->error("No existe el usuario {$usuario}.");
    }

    $nueva = password('Nueva contraseña (mínimo 10 caracteres, con letras y números)', required: true,
        validate: fn ($v) => \Illuminate\Support\Facades\Validator::make(['password' => $v], ['password' => [\App\Support\Contrasenas::personal()]])
            ->errors()->first('password') ?: null);
    $confirma = password('Repítela', required: true);
    if ($nueva !== $confirma) {
        return $this->error('No coinciden.');
    }

    $u->update(['password' => $nueva, 'activo' => true]);
    $this->info("Contraseña de {$usuario} actualizada.");
})->purpose('Cambiar la contraseña de un usuario del panel');

// Quita el prefijo «WEB-» de los folios ya creados (cuando se usaba FOLIO_PREFIJO=WEB) y los deja con el código de su sucursal: SPB-V000001.
Artisan::command('folios:quitar-web {--aplicar : Hace el cambio (sin esto solo muestra lo que haría)}', function () {
    $tablas = ['ventas', 'pedidos', 'pedidos_especiales', 'pagos_especiales'];
    $cambios = [];
    $choques = [];
    foreach ($tablas as $t) {
        $filas = \Illuminate\Support\Facades\DB::table($t)->where('folio', 'like', 'WEB-%')->get(['id', 'folio', 'sucursal_id']);
        foreach ($filas as $f) {
            $codigo = \Illuminate\Support\Facades\DB::table('sucursales')->where('id', $f->sucursal_id)->value('codigo') ?: 'SPB';
            $nuevo = $codigo.'-'.substr($f->folio, 4);
            if (\Illuminate\Support\Facades\DB::table($t)->where('folio', $nuevo)->exists()) {
                $choques[] = "$t: $f->folio → $nuevo (ya existe)";
            } else {
                $cambios[] = [$t, $f->id, $f->folio, $nuevo];
            }
        }
    }
    foreach ($choques as $c) {
        $this->error("Choque: $c");
    }
    if ($choques) {
        return $this->error('No se cambió nada: resuelve los choques primero.') ?: 1;
    }
    foreach ($cambios as [$t, $id, $viejo, $nuevo]) {
        $this->line(($this->option('aplicar') ? 'Cambiando' : 'Cambiaría')." $t: $viejo → $nuevo");
    }
    if (! $cambios) {
        return $this->info('No hay folios con prefijo WEB-.');
    }
    if (! $this->option('aplicar')) {
        return $this->comment(count($cambios).' folio(s). Para hacerlo: php artisan folios:quitar-web --aplicar');
    }
    \Illuminate\Support\Facades\DB::transaction(function () use ($cambios) {
        foreach ($cambios as [$t, $id, , $nuevo]) {
            \Illuminate\Support\Facades\DB::table($t)->where('id', $id)->update(['folio' => $nuevo]);
        }
    });
    $this->info(count($cambios).' folio(s) actualizados.');
})->purpose('Cambia los folios WEB-… ya creados al código de su sucursal (SPB-…)');

/*
 * Deja la base «en blanco» para empezar a usar el sistema de verdad: vacía TODAS las tablas de datos
 * (productos, ventas, pedidos, clientes, chat, bitácora, folios…) y conserva los USUARIOS, los roles y la sucursal,
 * los ajustes del sitio, las unidades de medida y las temporadas.
 * Sin --aplicar solo muestra qué haría. NO se puede deshacer: haz antes un respaldo (Railway → MySQL → Backups).
 */
Artisan::command('datos:vaciar {--aplicar : Hace el borrado (sin esto solo muestra el plan)} {--forzar : No pide escribir VACIAR (para pruebas)}', function () {
    // Se conservan: los usuarios y lo que ellos necesitan (roles, sucursal), los ajustes del sitio (nombre, colores, ancho del ticket),
    // las unidades de medida y las temporadas, y las tablas del sistema (migraciones, sesiones…).
    $conserva = ['migrations', 'usuarios', 'roles', 'sucursales', 'configuracion_sitio', 'unidades_medida', 'temporadas',
        'sessions', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs', 'password_reset_tokens'];
    $tablas = collect(\Illuminate\Support\Facades\Schema::getTableListing())
        ->map(fn ($t) => str_contains($t, '.') ? substr(strrchr($t, '.'), 1) : $t)
        ->reject(fn ($t) => in_array($t, $conserva, true))->values();

    $this->line('Base de datos: <info>'.\Illuminate\Support\Facades\DB::connection()->getDatabaseName().'</info> ('.\Illuminate\Support\Facades\DB::getDriverName().')');
    $this->line('Se CONSERVAN los usuarios: <info>'.\Illuminate\Support\Facades\DB::table('usuarios')->count().'</info> (con sus roles y la sucursal), los ajustes del sitio, las unidades de medida, las temporadas y la sesión abierta.');
    $this->newLine();
    $total = 0;
    foreach ($tablas as $t) {
        $n = \Illuminate\Support\Facades\DB::table($t)->count();
        $total += $n;
        $this->line(sprintf('  %-26s %6d fila(s)', $t, $n));
    }
    $this->newLine();
    $this->warn("Se vaciarían {$tablas->count()} tablas ($total filas en total). Los folios vuelven a empezar en 1.");

    if (! $this->option('aplicar')) {
        return $this->comment('Solo simulación. Para borrar de verdad: php artisan datos:vaciar --aplicar');
    }
    if (! $this->option('forzar') && $this->ask('Escribe VACIAR para borrar todo esto (no se puede deshacer)') !== 'VACIAR') {
        return $this->error('Cancelado: no se borró nada.') ?: 1;
    }

    \Illuminate\Support\Facades\Schema::disableForeignKeyConstraints();
    try {
        // Se vacía tabla por tabla; si alguna no se deja por sus relaciones (por ejemplo SQLite dentro de una transacción),
        // se reintenta después de vaciar las que dependen de ella.
        $pendientes = $tablas->all();
        while ($pendientes) {
            $siguen = [];
            foreach ($pendientes as $t) {
                try {
                    \Illuminate\Support\Facades\DB::table($t)->truncate();
                } catch (\Illuminate\Database\QueryException $e) {
                    $siguen[] = $t;
                    $ultimo = $e;
                }
            }
            if (count($siguen) === count($pendientes)) {
                throw $ultimo;                              // ninguna avanzó: algo raro, se corta
            }
            $pendientes = $siguen;
        }
    } finally {
        \Illuminate\Support\Facades\Schema::enableForeignKeyConstraints();
    }
    $this->call('db:seed', ['--force' => true]);       // por si faltara algo base (no pisa nada ni toca a los usuarios)
    $this->info('Listo: datos del negocio vaciados; usuarios y ajustes conservados.');
})->purpose('Vacía todas las tablas de datos y conserva los usuarios (empezar de cero)');
