<?php

use App\Models\Cliente;
use App\Models\Usuario;
use Illuminate\Support\Facades\Broadcast;

// Canal del personal: avisos de pedidos, pedidos especiales, mensajes y caja.
Broadcast::channel('panel', fn ($user) => $user instanceof Usuario && $user->activo, ['guards' => ['web']]);

// Canal de cada cliente: solo él escucha sus respuestas del chat y cambios de sus pedidos.
Broadcast::channel('cliente.{id}', fn ($user, $id) => $user instanceof Cliente && (int) $user->id === (int) $id, ['guards' => ['cliente']]);
