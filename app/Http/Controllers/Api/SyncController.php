<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\InstaladorEscritorio;
use App\Services\Sincronizacion;
use App\Services\SincronizacionArchivos;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SyncController extends Controller
{
    private function autorizar(Request $request): ?JsonResponse
    {
        $token = (string) config('sync.token');
        if ($token === '') {
            return response()->json(['error' => 'La sincronización no está activada en este servidor.'], 503);
        }
        if (! hash_equals($token, (string) $request->bearerToken())) {
            return response()->json(['error' => 'No autorizado.'], 401);
        }

        return null;
    }

    public function estado(Request $request, InstaladorEscritorio $instalador): JsonResponse
    {
        // «instalador» = la versión que el administrador dejó para descargar; la PC avisa si es más nueva que la suya.
        return $this->autorizar($request) ?? response()->json([
            'ok' => true,
            'version' => trim((string) @file_get_contents(base_path('VERSION'))),
            'instalador' => $instalador->version(),
        ]);
    }

    /** Versión del instalador publicado en el panel (la app de escritorio la consulta al abrir para actualizarse). */
    public function version(Request $request, InstaladorEscritorio $instalador): JsonResponse
    {
        if ($no = $this->autorizar($request)) {
            return $no;
        }
        $nombre = $instalador->nombre();

        return response()->json($nombre ? ['version' => $instalador->version($nombre), 'nombre' => $nombre, 'sha256' => $instalador->sha256($nombre)] : ['version' => null]);
    }

    public function instalador(Request $request, InstaladorEscritorio $instalador)
    {
        if ($no = $this->autorizar($request)) {
            return $no;
        }
        $ruta = $instalador->ruta();
        abort_unless($ruta, 404);

        return response()->download($ruta, basename($ruta), ['Cache-Control' => 'private, no-store']);
    }

    /** La PC pide lo que cambió en la web (pedidos, clientes, chat) desde su último cursor. */
    public function bajar(Request $request, Sincronizacion $sync): JsonResponse
    {
        if ($no = $this->autorizar($request)) {
            return $no;
        }
        $datos = $request->validate([
            'tabla' => ['required', 'string', 'in:'.implode(',', Sincronizacion::tablasDeBajada())],
            'cursor' => ['nullable', 'string', 'max:60'],
            'despues' => ['nullable', 'array', 'size:2'],
        ]);
        [$filas, $llave, $ids] = $sync->pagina($datos['tabla'], $datos['cursor'] ?? null, $datos['despues'] ?? null);

        return response()->json(['filas' => $filas, 'llave' => $llave, 'ids' => $ids]);
    }

    /** Filas hijas (renglones y estados de pedido) de unos pedidos de la web. */
    public function bajarHijos(Request $request, Sincronizacion $sync): JsonResponse
    {
        if ($no = $this->autorizar($request)) {
            return $no;
        }
        $datos = $request->validate([
            'tabla' => ['required', 'string', 'in:'.implode(',', Sincronizacion::tablasDeBajada())],
            'ids' => ['required', 'array', 'max:200'],
            'ids.*' => ['integer'],
        ]);
        abort_unless(isset(Sincronizacion::TABLAS[$datos['tabla']]['hijo_de']), 422);

        return response()->json(['filas' => $sync->hijos($datos['tabla'], $datos['ids'])]);
    }

    public function archivos(Request $request, SincronizacionArchivos $archivos): JsonResponse
    {
        return $this->autorizar($request) ?? response()->json(['archivos' => $archivos->listar()]);
    }

    public function subirArchivo(Request $request, SincronizacionArchivos $archivos): JsonResponse
    {
        if ($no = $this->autorizar($request)) {
            return $no;
        }
        $datos = $request->validate([
            'ruta' => ['required', 'string', 'max:200'],
            'archivo' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,gif,webp', 'max:'.SincronizacionArchivos::MAX_KB],
        ]);
        if (! SincronizacionArchivos::rutaValida($datos['ruta'])) {
            return response()->json(['error' => 'Ruta no permitida.'], 422);
        }
        $archivos->guardar($datos['ruta'], $request->file('archivo'));

        return response()->json(['ok' => true]);
    }

    public function bajarArchivo(Request $request, SincronizacionArchivos $archivos)
    {
        if ($no = $this->autorizar($request)) {
            return $no;
        }
        $path = $archivos->ruta((string) $request->query('ruta'));
        abort_unless($path, 404);

        return response()->file($path);
    }

    public function subir(Request $request, Sincronizacion $sync): JsonResponse
    {
        if ($no = $this->autorizar($request)) {
            return $no;
        }
        $datos = $request->validate([
            'tabla' => ['required', 'string', 'in:'.implode(',', array_keys(Sincronizacion::TABLAS))],
            'filas' => ['required', 'array', 'max:500'],
        ]);

        $resultado = DB::transaction(fn () => $sync->importar($datos['tabla'], $datos['filas']));

        return response()->json($resultado, empty($resultado['errores']) ? 200 : 207);
    }
}
