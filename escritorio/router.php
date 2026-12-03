<?php
// Enrutador del servidor local de escritorio: archivos estáticos tal cual, lo demás a Laravel.
$publico = realpath(__DIR__.'/../public');
$ruta = rawurldecode(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');

// Las fotos subidas viven en la carpeta de datos (no se pierden al actualizar el programa).
$subidas = getenv('UPLOADS_PATH');
if ($subidas && str_starts_with($ruta, '/uploads/')) {
    $archivo = realpath($subidas.'/'.substr($ruta, 9));
    if ($archivo && is_file($archivo) && str_starts_with($archivo, realpath($subidas))) {
        $mimes = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif', 'webp' => 'image/webp', 'svg' => 'image/svg+xml'];
        header('Content-Type: '.($mimes[strtolower(pathinfo($archivo, PATHINFO_EXTENSION))] ?? 'application/octet-stream'));
        readfile($archivo);
        return true;
    }
    http_response_code(404);
    return true;
}

$archivo = realpath($publico.$ruta);
if ($ruta !== '/' && $archivo && is_file($archivo) && ! str_ends_with($archivo, '.php') && str_starts_with($archivo, $publico)) {
    return false;
}
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['SCRIPT_FILENAME'] = $publico.DIRECTORY_SEPARATOR.'index.php';
chdir($publico);
require $_SERVER['SCRIPT_FILENAME'];
