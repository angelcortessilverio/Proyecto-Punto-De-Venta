<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Aviso ligero por sockets: solo dice "qué cambió" (pedidos, especiales, chat, caja…);
 * la pantalla vuelve a pedir sus datos a las rutas de siempre (con permisos y todo).
 */
class AvisoTiempoReal implements ShouldBroadcastNow
{
    use Dispatchable;

    /** @param string $canal 'panel' o 'cliente.{id}' */
    public function __construct(public string $canal, public string $tipo, public array $datos = []) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel($this->canal)];
    }

    public function broadcastAs(): string
    {
        return 'aviso';
    }

    public function broadcastWith(): array
    {
        return ['tipo' => $this->tipo] + $this->datos;
    }
}
