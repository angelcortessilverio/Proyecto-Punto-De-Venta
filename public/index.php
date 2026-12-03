<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

// Si el sitio se abre sin /public en la URL (el .htaccess de la carpeta raíz lo atiende desde aquí),
// se ajusta la ruta base para que los enlaces salgan como http://localhost/dulceria/... y no con /public.
$base = dirname(dirname($_SERVER['SCRIPT_NAME'] ?? ''));
if ($base !== '' && $base !== '/' && $base !== '\\' && str_ends_with($_SERVER['SCRIPT_NAME'], '/public/index.php')
    && str_starts_with($_SERVER['REQUEST_URI'] ?? '', $base) && ! str_starts_with($_SERVER['REQUEST_URI'], $base.'/public')) {
    $_SERVER['SCRIPT_NAME'] = $base.'/index.php';
    $_SERVER['PHP_SELF'] = $base.'/index.php'.($_SERVER['PATH_INFO'] ?? '');
}

// Determine if the application is in maintenance mode...
if (file_exists($maintenance = __DIR__.'/../storage/framework/maintenance.php')) {
    require $maintenance;
}

// Register the Composer autoloader...
require __DIR__.'/../vendor/autoload.php';

// Bootstrap Laravel and handle the request...
/** @var Application $app */
$app = require_once __DIR__.'/../bootstrap/app.php';

$app->handleRequest(Request::capture());
