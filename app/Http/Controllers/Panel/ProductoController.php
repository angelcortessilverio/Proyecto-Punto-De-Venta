<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Models\Categoria;
use App\Models\Producto;
use App\Models\UnidadMedida;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class ProductoController extends Controller
{
    public function index(Request $request)
    {
        $q = trim((string) $request->query('q'));

        $productos = Producto::with(['categoria.padre', 'marca', 'temporada', 'articulos.unidadMedida'])
            ->when($q !== '', function ($consulta) use ($q) {
                $consulta->where(function ($w) use ($q) {
                    $w->where('nombre', 'like', "%{$q}%")
                        ->orWhereHas('articulos', fn ($a) => $a->where('codigo_barras', $q))
                        ->orWhereHas('marca', fn ($m) => $m->where('nombre', 'like', "%{$q}%"));
                });
            })
            ->when($request->filled('categoria'), fn ($c) => $c->where('categoria_id', $request->query('categoria')))
            ->orderBy('nombre')
            ->paginate(20)
            ->withQueryString();

        return view('panel.productos.index', [
            'productos' => $productos,
            'categorias' => $this->categorias(),
            'q' => $q,
        ]);
    }

    public function create(Request $request)
    {
        return view('panel.productos.form', [
            'producto' => new Producto([
                'visible_tienda' => true, 'activo' => true,
                // Al encadenar productos ("Registrar otro producto") se arrastran la categoría, la marca y la temporada del anterior.
                'categoria_id' => $request->query('categoria_id') ?: null,
                'marca_id' => $request->query('marca_id') ?: null,
                'temporada_id' => $request->query('temporada_id') ?: null,
            ]),
            'categorias' => $this->categorias(),
            'codigoInicial' => $request->query('codigo'),
        ]);
    }

    public function store(Request $request)
    {
        $producto = Producto::create($this->validar($request));

        $destino = route('panel.productos.edit', $producto);
        if ($request->filled('codigo')) {
            $destino .= '?codigo='.urlencode($request->input('codigo'));
        }

        return redirect($destino)->with('ok', 'Producto creado. Ahora agrega sus artículos (pieza, caja, bolsa…).');
    }

    public function edit(Request $request, Producto $producto)
    {
        $producto->load(['articulos.unidadMedida', 'articulos.contiene.unidadMedida', 'articulos.unidadContenida', 'articulos.preciosMayoreo']);

        return view('panel.productos.form', [
            'producto' => $producto,
            'categorias' => $this->categorias(),
            'unidades' => UnidadMedida::where('activo', true)->orderBy('id')->get(),
            'codigoInicial' => $request->query('codigo'),
        ]);
    }

    public function update(Request $request, Producto $producto)
    {
        $datos = $this->validar($request, $producto);
        $producto->update($datos);

        return back()->with('ok', 'Producto actualizado.');
    }

    public function destroy(Producto $producto)
    {
        $tieneHistorial = $producto->articulos()->whereHas('movimientos')->exists();
        if ($tieneHistorial) {
            $producto->update(['activo' => false, 'visible_tienda' => false]);

            return redirect()->route('panel.productos.index')->with('ok', 'El producto tiene movimientos, así que se desactivó en lugar de borrarse.');
        }

        if ($producto->imagen) {
            Storage::disk('publico')->delete($producto->imagen);
        }
        $producto->delete();

        return redirect()->route('panel.productos.index')->with('ok', 'Producto borrado.');
    }

    private function validar(Request $request, ?Producto $producto = null): array
    {
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:150'],
            'categoria_id' => ['nullable', 'exists:categorias,id'],
            'temporada_id' => ['nullable', 'exists:temporadas,id'],
            'marca_id' => ['nullable', 'exists:marcas,id'],
            'descripcion' => ['nullable', 'string', 'max:2000'],
            'imagen' => ['nullable', 'image', 'max:4096'],
        ]);
        $datos['visible_tienda'] = $request->boolean('visible_tienda');
        $datos['activo'] = $request->boolean('activo');

        unset($datos['imagen']);
        if ($request->hasFile('imagen')) {
            if ($producto?->imagen) {
                Storage::disk('publico')->delete($producto->imagen);
            }
            $datos['imagen'] = $request->file('imagen')->store('productos', 'publico');
        }

        return $datos;
    }

    private function categorias()
    {
        return Categoria::with('padre')->where('activo', true)
            ->orderByRaw('COALESCE(padre_id, id), padre_id IS NOT NULL, nombre')->get();
    }
}
