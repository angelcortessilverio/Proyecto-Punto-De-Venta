<?php

return [
    // En la PC de escritorio: dirección de la web y clave compartida. En la web: solo la clave.
    'url' => env('SYNC_URL'),
    'token' => env('SYNC_TOKEN'),
    // Prefijo de folio de este nodo en lugar del código de sucursal (la web usa WEB). Vacío = código de la sucursal.
    // Cada cuántos minutos sincroniza la PC (1 a 30). Menos minutos = el chat y los pedidos llegan más rápido.
    'cada_minutos' => env('SYNC_CADA_MINUTOS', 2),
    'prefijo_folio' => env('FOLIO_PREFIJO'),
];
