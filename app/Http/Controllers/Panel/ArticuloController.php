<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Models\Articulo;
use App\Models\Producto;
use App\Services\Inventario;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ArticuloController extends Controller
{
    public function store(Request $request, Producto $producto, Inventario $inventario)
    {
        $datos = $this->validar($request, $producto);
        $stockInicial = (float) $request->input('stock_inicial', 0);

        DB::transaction(function () use ($producto, $datos, $stockInicial, $inventario) {
            $articulo = $producto->articulos()->create($datos);
            if ($stockInicial > 0) {
                $inventario->mover($articulo, Inventario::ENTRADA, $stockInicial, 'manual', [
                    'costo_unitario' => $datos['costo'] ?: null,
                    'nota' => 'Stock inicial al dar de alta',
                ]);
            }
        });

        return back()->with('ok', 'Artículo agregado.');
    }

    public function update(Request $request, Articulo $articulo)
    {
        $articulo->update($this->validar($request, $articulo->producto, $articulo));

        return back()->with('ok', 'Artículo actualizado.');
    }

    public function destroy(Articulo $articulo)
    {
        $enUso = $articulo->movimientos()->exists()
            || DB::table('pedido_detalles')->where('articulo_id', $articulo->id)->exists()
            || DB::table('venta_detalles')->where('articulo_id', $articulo->id)->exists();

        if ($enUso) {
            $articulo->update(['activo' => false]);

            return back()->with('ok', 'El artículo tiene historial, así que se desactivó en lugar de borrarse.');
        }

        $articulo->delete();

        return back()->with('ok', 'Artículo borrado.');
    }

    private function validar(Request $request, Producto $producto, ?Articulo $articulo = null): array
    {
        $datos = $request->validate([
            'unidad_medida_id' => ['required', 'exists:unidades_medida,id',
                Rule::unique('articulos')->where('producto_id', $producto->id)->ignore($articulo?->id)],
            'codigo_barras' => ['required', 'string', 'max:50', Rule::unique('articulos')->ignore($articulo?->id)],
            'precio' => ['required', 'numeric', 'min:0'],
            'costo' => ['nullable', 'numeric', 'min:0'],
            'stock_minimo' => ['nullable', 'numeric', 'min:0'],
            'contiene_articulo_id' => ['nullable', Rule::exists('articulos', 'id')->where('producto_id', $producto->id),
                Rule::notIn(array_filter([$articulo?->id]))],
            'cantidad_contenida' => ['nullable', 'required_with:contiene_articulo_id', 'numeric', 'gt:0'],
            'stock_inicial' => ['nullable', 'numeric', 'min:0'],
        ], [
            'unidad_medida_id.unique' => 'Este producto ya tiene un artículo con esa unidad de medida.',
            'codigo_barras.unique' => 'Ese código de barras ya está registrado en otro artículo.',
            'cantidad_contenida.required_with' => 'Indica cuántas unidades contiene.',
        ]);

        unset($datos['stock_inicial']);
        $datos['codigo_barras'] = trim($datos['codigo_barras']);
        $datos['costo'] = $datos['costo'] ?? 0;
        $datos['stock_minimo'] = $datos['stock_minimo'] ?? 0;
        $datos['activo'] = $articulo ? $request->boolean('activo') : true;
        if (empty($datos['contiene_articulo_id'])) {
            $datos['contiene_articulo_id'] = null;
            $datos['cantidad_contenida'] = null;
        }

        return $datos;
    }
}
