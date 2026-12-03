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
