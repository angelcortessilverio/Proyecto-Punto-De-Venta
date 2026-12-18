<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Models\Articulo;
use App\Models\MovimientoInventario;
use App\Models\Rol;
use App\Services\Inventario;
use Illuminate\Http\Request;
use InvalidArgumentException;

/** Entrada de mercancía escaneando el código de barras. */
class EntradaController extends Controller
{
    public function index(Request $request)
    {
        $recientes = MovimientoInventario::with(['articulo.producto', 'articulo.unidadMedida', 'usuario'])
            ->where('tipo', Inventario::ENTRADA)
            ->whereDate('fecha', today())
            ->latest('id')
            ->limit(30)
            ->get();

        return view('panel.inventario.entrada', [
            'recientes' => $recientes->map(fn ($m) => $this->renglon($m)),
            'puedeCrear' => $request->user()->tieneNivel(Rol::DUENO),
        ]);
    }

    public function buscar(Request $request)
    {
        $request->validate(['codigo' => ['required', 'string', 'max:50']]);
        $articulo = Articulo::with(['producto', 'unidadMedida'])
            ->where('codigo_barras', trim($request->input('codigo')))
            ->first();

        if (! $articulo) {
            // Sin código exacto: el dueño puede buscar por nombre (quien solo escanea, no).
            $q = trim($request->input('codigo'));
            if ($request->user()->tieneNivel(Rol::DUENO) && mb_strlen($q) >= 2) {
                $lista = Articulo::with(['producto', 'unidadMedida'])
                    ->whereHas('producto', fn ($p) => $p->where('nombre', 'like', "%{$q}%"))
                    ->orderBy('producto_id')->limit(15)->get();
                if ($lista->isNotEmpty()) {
                    return response()->json(['encontrado' => false, 'resultados' => $lista->map(fn ($a) => $this->articulo($a))->values()]);
                }
            }

            return response()->json(['encontrado' => false], 404);
        }

        return response()->json(['encontrado' => true, 'articulo' => $this->articulo($articulo)]);
    }

    public function store(Request $request, Inventario $inventario)
    {
        $datos = $request->validate([
            'articulo_id' => ['required', 'exists:articulos,id'],
            'cantidad' => ['required', 'numeric', 'gt:0', 'max:100000'],
            'costo_unitario' => ['nullable', 'numeric', 'min:0'],
            'manual' => ['nullable', 'boolean'],
        ]);
        // «Manual» (elegido por nombre, sin escanear) solo lo registra el dueño; para los demás siempre es escaneo.
        $metodo = $request->boolean('manual') && $request->user()->tieneNivel(Rol::DUENO) ? 'manual' : 'escaneo';

        try {
            $mov = $inventario->mover($datos['articulo_id'], Inventario::ENTRADA, (float) $datos['cantidad'], $metodo, [
                'costo_unitario' => $datos['costo_unitario'] ?? null,
            ]);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        $mov->load(['articulo.producto', 'articulo.unidadMedida', 'usuario']);

        return response()->json([
            'movimiento' => $this->renglon($mov),
            'articulo' => $this->articulo($mov->articulo),
        ]);
    }

    private function articulo(Articulo $a): array
    {
        return [
            'id' => $a->id,
            'codigo' => $a->codigo_barras,
            'nombre' => $a->producto->nombre,
            'um' => $a->unidadMedida->nombre,
            'stock' => (float) $a->stock,
            'disponible' => $a->stock_disponible,
            'costo' => (float) $a->costo,
            'precio' => (float) $a->precio,
            'activo' => $a->activo && $a->producto->activo,
        ];
    }

    private function renglon(MovimientoInventario $m): array
    {
        return [
            'id' => $m->id,
            'hora' => $m->fecha->format('H:i'),
            'nombre' => $m->articulo->producto->nombre,
            'um' => $m->articulo->unidadMedida->abreviatura,
            'codigo' => $m->articulo->codigo_barras,
            'cantidad' => (float) $m->cantidad,
            'stock' => (float) $m->stock_resultante,
            'usuario' => $m->usuario?->nombre,
        ];
    }
}
