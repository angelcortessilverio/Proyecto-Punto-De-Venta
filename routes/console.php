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
