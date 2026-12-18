<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Models\Articulo;
use App\Models\MovimientoInventario;
use App\Models\Rol;
use App\Services\Inventario;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

/**
 * Desempacar y ajustar inventario.
 * Empleado y encargado: solo escaneando el código. Dueño y administrador: también eligiendo de la lista (manual).
 */
class InventarioController extends Controller
{
    public function ajustes(Request $request)
    {
        return view('panel.inventario.ajustes', ['puedeManual' => $request->user()->tieneNivel(Rol::DUENO)]);
    }

    /** Administrador: lista de artículos para corregir existencias y mínimos sin escanear. */
    public function administrar(Request $request)
    {
        $q = trim((string) $request->query('q'));
        $articulos = Articulo::with(['producto', 'unidadMedida'])
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('codigo_barras', 'like', "%{$q}%")
                ->orWhereHas('producto', fn ($p) => $p->where('nombre', 'like', "%{$q}%"))))
            ->when($request->boolean('bajos'), fn ($w) => $w->whereColumn('stock', '<=', 'stock_minimo'))
            ->orderBy('producto_id')->orderBy('id')->paginate(30)->withQueryString();

        return view('panel.inventario.administrar', ['articulos' => $articulos]);
    }

    public function guardarAjuste(Request $request, Articulo $articulo, Inventario $inventario)
    {
        $datos = $request->validate([
            'conteo' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'stock_minimo' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'nota' => ['nullable', 'string', 'max:200'],
        ]);

        try {
            $mov = $inventario->ajustarConteo($articulo, (float) $datos['conteo'], 'manual', $datos['nota'] ?? null);
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['conteo' => $e->getMessage()]);
        }
        if (isset($datos['stock_minimo'])) {
            $articulo->update(['stock_minimo' => $datos['stock_minimo']]);
        }

        return back()->with('ok', "{$articulo->producto->nombre} ({$articulo->unidadMedida->nombre}): ".($mov ? 'stock ajustado a '.(+$datos['conteo']).'.' : 'sin cambios en existencias.'));
    }

    /** Busca un artículo. Por código (escaneo) cualquiera; por nombre solo dueño+. */
    public function buscar(Request $request)
    {
        $q = trim((string) $request->query('q'));
        $base = Articulo::with(['producto', 'unidadMedida', 'contiene.unidadMedida']);

        $exacto = (clone $base)->where('codigo_barras', $q)->first();
        if ($exacto) {
            return response()->json(['metodo' => 'escaneo', 'resultados' => [$this->json($exacto)]]);
        }
        if (! $request->user()->tieneNivel(Rol::DUENO) || mb_strlen($q) < 2) {
            return response()->json(['message' => "El código {$q} no está registrado."], 404);
        }

        $lista = $base->whereHas('producto', fn ($p) => $p->where('nombre', 'like', "%{$q}%"))->limit(15)->get();

        return response()->json(['metodo' => 'manual', 'resultados' => $lista->map(fn ($a) => $this->json($a))]);
    }

    public function aplicar(Request $request, Inventario $inventario)
    {
        $esDueno = $request->user()->tieneNivel(Rol::DUENO);
        $datos = $request->validate([
            'metodo' => ['required', Rule::in($esDueno ? ['escaneo', 'manual'] : ['escaneo'])],
            // Escaneo: el artículo se identifica por su código; manual: por id (solo dueño+).
            'codigo' => ['required_if:metodo,escaneo', 'nullable', 'string', 'max:50'],
            'articulo_id' => ['required_if:metodo,manual', 'nullable', 'exists:articulos,id'],
            'accion' => ['required', Rule::in(['desempacar', 'empaquetar', 'conteo', 'merma'])],
            'destino_id' => ['required_if:accion,empaquetar', 'nullable', 'exists:articulos,id'],
            'cantidad' => ['required', 'numeric', 'min:0', 'max:100000'],
            'nota' => ['nullable', 'string', 'max:200'],
        ], ['metodo.in' => 'Tu rol solo puede ajustar inventario escaneando el código de barras.']);

        $a = $datos['metodo'] === 'escaneo'
            ? Articulo::with('producto')->where('codigo_barras', trim($datos['codigo']))->first()
            : Articulo::with('producto')->find($datos['articulo_id']);
        if (! $a) {
            return response()->json(['message' => 'No se encontró el artículo.'], 404);
        }
        $cant = (float) $datos['cantidad'];

        try {
            $texto = match ($datos['accion']) {
                'desempacar' => (function () use ($inventario, $a, $cant, $datos) {
                    [, $entrada] = $inventario->desempacar($a, $cant, $datos['metodo']);

                    return "Se abrieron {$cant}; entraron ".(+$entrada->cantidad).' al stock.';
                })(),
                'empaquetar' => (function () use ($inventario, $a, $cant, $datos) {
                    $res = $inventario->empaquetar($a, $cant, Articulo::findOrFail($datos['destino_id']), $datos['metodo']);

                    return "Se armaron {$res['paquetes']} paquete(s) usando ".(+$res['usado']).'.'.match (true) {
                        $res['sobrante'] <= 0 => '',
                        $res['a_piezas'] => ' Sobraron '.(+$res['sobrante']).' que quedaron como piezas.',
                        default => ' Quedan '.(+$res['sobrante']).' sin empaquetar en lo que no se usó.',
                    };
                })(),
                'conteo' => ($m = $inventario->ajustarConteo($a, $cant, $datos['metodo'], $datos['nota'] ?? null))
                    ? 'Stock ajustado: '.($m->cantidad > 0 ? '+' : '').(+$m->cantidad).", ahora hay {$cant}."
                    : 'El conteo coincide con el sistema; no hubo cambios.',
                'merma' => (function () use ($inventario, $a, $cant, $datos) {
                    if ($cant <= 0) {
                        throw new InvalidArgumentException('Indica cuántas piezas se perdieron.');
                    }
                    if ($cant > $a->stock_disponible) {
                        throw new InvalidArgumentException("Solo hay {$a->stock_disponible} disponibles (lo demás está apartado).");
                    }
                    $inventario->mover($a, Inventario::MERMA, -$cant, $datos['metodo'], ['nota' => $datos['nota'] ?: 'Merma']);

                    return "Merma registrada: -{$cant}.";
                })(),
            };
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'message' => "{$a->producto->nombre}: {$texto}",
            'articulo' => $this->json($a->fresh(['producto', 'unidadMedida', 'contiene.unidadMedida'])),
        ]);
    }

    /** Kardex: historial de movimientos. */
    public function movimientos(Request $request)
    {
        $movs = MovimientoInventario::with(['articulo.producto', 'articulo.unidadMedida', 'usuario', 'venta'])
            ->when($request->filled('articulo'), fn ($q) => $q->where('articulo_id', $request->query('articulo')))
            ->when($request->filled('tipo'), fn ($q) => $q->where('tipo', $request->query('tipo')))
            ->when($request->filled('desde'), fn ($q) => $q->whereDate('fecha', '>=', $request->query('desde')))
            ->when($request->filled('hasta'), fn ($q) => $q->whereDate('fecha', '<=', $request->query('hasta')))
            ->latest('id')->paginate(50)->withQueryString();

        return view('panel.inventario.movimientos', [
            'movs' => $movs,
            'articulo' => $request->filled('articulo') ? Articulo::with(['producto', 'unidadMedida'])->find($request->query('articulo')) : null,
        ]);
    }

    private function json(Articulo $a): array
    {
        $empaquetables = app(Inventario::class)->empaquetables($a)->map(fn (Articulo $d) => [
            'id' => $d->id,
            'nombre' => $d->unidadMedida->nombre.' de '.$d->contenidoTexto(),
            'por_paquete' => (float) $d->cantidad_contenida,
            'por_origen' => $a->contenidoEn((int) $d->contiene_unidad_id),
            'sueltas' => (int) $a->unidad_medida_id === (int) $d->contiene_unidad_id,
            'a_piezas' => Articulo::where('producto_id', $a->producto_id)->where('unidad_medida_id', $d->contiene_unidad_id)->exists(),
        ])->values();

        return [
            'id' => $a->id,
            'codigo' => $a->codigo_barras,
            'nombre' => $a->producto->nombre,
            'um' => $a->unidadMedida->nombre,
            'stock' => (float) $a->stock,
            'apartado' => (float) $a->stock_apartado,
            'disponible' => $a->stock_disponible,
            'contiene' => $a->contiene
                ? (+$a->cantidad_contenida).' '.$a->contiene->unidadMedida->nombre.(+$a->cantidad_contenida == 1 ? '' : 's')
                : null,
            'empaquetables' => $empaquetables,
        ];
    }
}
