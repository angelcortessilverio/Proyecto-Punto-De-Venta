<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Models\Articulo;
use App\Models\Producto;
use App\Models\UnidadMedida;
use App\Services\Inventario;
use App\Support\CodigoBarras;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ArticuloController extends Controller
{
    public function store(Request $request, Producto $producto, Inventario $inventario)
    {
        $stockInicial = (float) $request->input('stock_inicial', 0);

        DB::transaction(function () use ($request, $producto, $stockInicial, $inventario) {
            $datos = $this->validar($request, $producto);
            $articulo = $producto->articulos()->create($datos);
            if ($stockInicial > 0) {
                $inventario->mover($articulo, Inventario::ENTRADA, $stockInicial, 'manual', [
                    'costo_unitario' => $datos['costo'] ?: null,
                    'nota' => 'Stock inicial al dar de alta',
                ]);
            }
        });

        // Se regresa justo al formulario de «Agregar artículo» (ya limpio), para seguir capturando presentaciones sin bajar a buscarlo.
        return redirect(strtok(url()->previous(), '#').'#agregar-articulo')->with('ok', 'Artículo agregado. Puedes agregar otra presentación o pasar a otro producto.');
    }

    public function update(Request $request, Articulo $articulo)
    {
        DB::transaction(fn () => $articulo->update($this->validar($request, $articulo->producto, $articulo)));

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

    /**
     * Valida y arma los datos del artículo. Además:
     *  - sin código de barras genera uno interno;
     *  - la unidad de medida (y la que «contiene») puede ser nueva: se registra en el momento;
     *  - «contiene» (unidad + cantidad) es solo informativo; con «se puede desempacar» se enlaza con el artículo de esa unidad (si falta, se crea con precio y costo proporcionales).
     * Se llama dentro de una transacción: si algo falla, no queda nada a medias.
     */
    private function validar(Request $request, Producto $producto, ?Articulo $articulo = null): array
    {
        $datos = $request->validate([
            'unidad_medida_id' => ['required'],
            'unidad_nueva_nombre' => ['nullable', 'required_if:unidad_medida_id,__nueva', 'string', 'max:50'],
            'unidad_nueva_abreviatura' => ['nullable', 'required_if:unidad_medida_id,__nueva', 'string', 'max:10'],
            'codigo_barras' => ['nullable', 'string', 'max:50', Rule::unique('articulos')->ignore($articulo?->id)],
            'precio' => ['required', 'numeric', 'min:0'],
            'costo' => ['nullable', 'numeric', 'min:0'],
            'stock_minimo' => ['nullable', 'numeric', 'min:0'],
            'contiene_unidad_id' => ['nullable', Rule::requiredIf(fn () => filled($request->input('cantidad_contenida')) && blank($request->input('contiene_articulo_id')))],
            'desempacable' => ['nullable', 'boolean'],
            'solo_en_linea' => ['nullable', 'boolean'],
            'a_granel' => ['nullable', 'boolean'],
            'contiene_nueva_nombre' => ['nullable', 'required_if:contiene_unidad_id,__nueva', 'string', 'max:50'],
            'contiene_nueva_abreviatura' => ['nullable', 'required_if:contiene_unidad_id,__nueva', 'string', 'max:10'],
            'contiene_articulo_id' => ['nullable', Rule::exists('articulos', 'id')->where('producto_id', $producto->id),
                Rule::notIn(array_filter([$articulo?->id]))],
            'cantidad_contenida' => ['nullable', 'required_with:contiene_articulo_id,contiene_unidad_id', 'numeric', 'gt:0'],
            'stock_inicial' => ['nullable', 'numeric', 'min:0'],
        ], [
            'codigo_barras.unique' => 'Ese código de barras ya está registrado en otro artículo.',
            'cantidad_contenida.required_with' => 'Indica cuántas unidades contiene.',
            'contiene_unidad_id.required' => 'Elige qué unidad contiene.',
            'unidad_nueva_nombre.required_if' => 'Escribe el nombre de la nueva unidad.',
            'unidad_nueva_abreviatura.required_if' => 'Escribe la abreviatura de la nueva unidad.',
            'contiene_nueva_nombre.required_if' => 'Escribe el nombre de la nueva unidad contenida.',
            'contiene_nueva_abreviatura.required_if' => 'Escribe la abreviatura de la nueva unidad contenida.',
        ]);

        // Unidad del artículo (existente o nueva) y que el producto no la tenga ya.
        $unidadId = $this->resolverUnidad($request->input('unidad_medida_id'), $request->input('unidad_nueva_nombre'), $request->input('unidad_nueva_abreviatura'), 'unidad_medida_id');
        $repetida = $producto->articulos()->where('unidad_medida_id', $unidadId)->when($articulo, fn ($q) => $q->where('id', '!=', $articulo->id))->exists();
        if ($repetida) {
            throw ValidationException::withMessages(['unidad_medida_id' => 'Este producto ya tiene un artículo con esa unidad de medida.']);
        }

        $datos['unidad_medida_id'] = $unidadId;
        $datos['codigo_barras'] = trim((string) ($datos['codigo_barras'] ?? '')) ?: CodigoBarras::generarInterno();
        $datos['costo'] = $datos['costo'] ?? 0;
        $datos['stock_minimo'] = $datos['stock_minimo'] ?? 0;
        $datos['activo'] = $articulo ? $request->boolean('activo') : true;
        $datos['solo_en_linea'] = $request->boolean('solo_en_linea');
        $datos['a_granel'] = $request->boolean('a_granel');

        // «Contiene» es un dato informativo (la caja trae 12 piezas): unidad + cantidad, sin exigir el artículo de esa unidad.
        // «Se puede desempacar» (opcional) además lo enlaza con el artículo de esa unidad (si no existe, se crea) para poder abrir cajas.
        $contenidoId = null;
        $contieneUnidadId = null;
        $desempacable = $request->boolean('desempacable');
        if (filled($request->input('contiene_unidad_id'))) {
            $contieneUnidadId = $this->resolverUnidad($request->input('contiene_unidad_id'), $request->input('contiene_nueva_nombre'), $request->input('contiene_nueva_abreviatura'), 'contiene_unidad_id');
            if ($contieneUnidadId === $unidadId) {
                throw ValidationException::withMessages(['contiene_unidad_id' => 'Un artículo no puede contenerse a sí mismo: elige otra unidad.']);
            }
            if ($desempacable) {
                $hijo = $producto->articulos()->where('unidad_medida_id', $contieneUnidadId)->first();
                if (! $hijo) {
                    $cantidad = (float) $datos['cantidad_contenida'];
                    $hijo = $producto->articulos()->create([
                        'unidad_medida_id' => $contieneUnidadId,
                        'codigo_barras' => CodigoBarras::generarInterno(),
                        'precio' => round((float) $datos['precio'] / $cantidad, 2),
                        'costo' => round((float) $datos['costo'] / $cantidad, 2),
                        'stock_minimo' => 0,
                        'activo' => true,
                    ]);
                }
                $contenidoId = $hijo->id;
            }
        } elseif (filled($datos['contiene_articulo_id'] ?? null)) {       // compatibilidad: se eligió directamente el artículo
            $contenidoId = (int) $datos['contiene_articulo_id'];
            $contieneUnidadId = Articulo::whereKey($contenidoId)->value('unidad_medida_id');
        }

        // Sin vueltas: si el contenido ya contiene a este artículo, desempacar daría un ciclo.
        if ($contenidoId && $articulo && Articulo::whereKey($contenidoId)->where('contiene_articulo_id', $articulo->id)->exists()) {
            throw ValidationException::withMessages(['contiene_unidad_id' => 'Ese artículo ya contiene a este: no pueden contenerse entre sí.']);
        }

        unset($datos['stock_inicial'], $datos['unidad_nueva_nombre'], $datos['unidad_nueva_abreviatura'], $datos['desempacable'],
            $datos['contiene_nueva_nombre'], $datos['contiene_nueva_abreviatura']);
        $datos['contiene_unidad_id'] = $contieneUnidadId;
        $datos['contiene_articulo_id'] = $contenidoId;
        if (! $contieneUnidadId) {
            $datos['cantidad_contenida'] = null;
        }
        return $datos;
    }

    /** Id de la unidad elegida; si es «nueva» la registra (o usa la que ya exista con ese nombre o abreviatura). */
    private function resolverUnidad(mixed $valor, ?string $nombre, ?string $abreviatura, string $campo): int
    {
        if ((string) $valor !== '__nueva') {
            if (! UnidadMedida::whereKey((int) $valor)->exists()) {
                throw ValidationException::withMessages([$campo => 'Esa unidad de medida no existe.']);
            }

            return (int) $valor;
        }

        $nombre = trim((string) $nombre);
        $abreviatura = mb_strtoupper(trim((string) $abreviatura));
        $existente = UnidadMedida::whereRaw('LOWER(nombre) = ?', [mb_strtolower($nombre)])
            ->orWhereRaw('LOWER(abreviatura) = ?', [mb_strtolower($abreviatura)])->first();

        return ($existente ?? UnidadMedida::create(['nombre' => $nombre, 'abreviatura' => $abreviatura, 'activo' => true]))->id;
    }
}
