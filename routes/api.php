<?php

use App\Http\Controllers\Api\SyncController;
use Illuminate\Support\Facades\Route;

// La PC de escritorio sube aquí sus ventas, cortes, inventario y catálogo (clave compartida en SYNC_TOKEN).
Route::post('/sync/subir', [SyncController::class, 'subir'])->middleware('throttle:240,1');
Route::get('/sync/estado', [SyncController::class, 'estado'])->middleware('throttle:60,1');
Route::get('/sync/bajar', [SyncController::class, 'bajar'])->middleware('throttle:240,1');
Route::post('/sync/bajar-hijos', [SyncController::class, 'bajarHijos'])->middleware('throttle:240,1');
Route::get('/sync/archivos', [SyncController::class, 'archivos'])->middleware('throttle:60,1');
Route::post('/sync/archivo', [SyncController::class, 'subirArchivo'])->middleware('throttle:240,1');
Route::get('/sync/archivo', [SyncController::class, 'bajarArchivo'])->middleware('throttle:240,1');
Route::get('/sync/version', [SyncController::class, 'version'])->middleware('throttle:60,1');
Route::get('/sync/instalador', [SyncController::class, 'instalador'])->middleware('throttle:20,1');
