<?php

namespace App\Http\Controllers\Tienda;

use App\Http\Controllers\Controller;
use App\Models\Banner;
use App\Models\Categoria;
use App\Models\Marca;
use App\Models\Producto;
use App\Models\Temporada;
use Illuminate\Http\Request;

class CatalogoController extends Controller
{
    public function inicio(Request $request)
    {
        $q = trim((string) $request->query('q'));
        $soloOfertas = $request->boolean('ofertas');
        $categoria = $request->filled('categoria') ? Categoria::where('slug', $request->query('categoria'))->first() : null;
        $ids = $categoria ? $categoria->subcategorias()->pluck('id')->push($categoria->id) : null;
        $marca = $request->filled('marca') ? Marca::where('slug', $request->query('marca'))->first() : null;
        $temporada = $request->filled('temporada') ? Temporada::where('slug', $request->query('temporada'))->first() : null;
        if ($temporada && ! $temporada->visible) {
            $temporada = null;
        }

        $conArticulos = ['articulos' => fn ($a) => $a->where('activo', true)
            ->with(['unidadMedida', 'preciosMayoreo', 'promocionVigente', 'contiene.unidadMedida', 'unidadContenida'])->orderBy('precio')];
        $enOferta = fn ($c) => $c->whereHas('articulos', fn ($a) => $a->where('activo', true)
            ->whereHas('promociones', fn ($p) => $p->vigentes()));
        $visibles = fn () => Producto::with($conArticulos + ['marca'])->where('activo', true)->where('visible_tienda', true)->deTemporadaVisible()
            ->whereHas('articulos', fn ($a) => $a->where('activo', true));

        $productos = $visibles()
            ->when($ids, fn ($c) => $c->whereIn('categoria_id', $ids))
            ->when($q !== '', fn ($c) => $c->where(fn ($w) => $w->where('nombre', 'like', "%{$q}%")->orWhereHas('marca', fn ($m) => $m->where('nombre', 'like', "%{$q}%"))))
            ->when($marca, fn ($c) => $c->where('marca_id', $marca->id))
            ->when($soloOfertas, $enOferta)
            ->when($temporada, fn ($c) => $c->where('temporada_id', $temporada->id))
            ->orderBy('nombre')
            ->paginate(24)->withQueryString();

        $portada = $q === '' && ! $categoria && ! $soloOfertas && ! $temporada && ! $marca;

        return view('tienda.inicio', [
            'productos' => $productos,
            'categoria' => $categoria,
            'q' => $q,
            'soloOfertas' => $soloOfertas,
            'temporada' => $temporada,
            'marca' => $marca,
            // Marcas disponibles dentro de la categoría elegida (para filtrar).
            'marcasCategoria' => $ids ? Marca::whereHas('productos', fn ($p) => $p->whereIn('categoria_id', $ids)->where('activo', true)->where('visible_tienda', true))->orderBy('nombre')->get() : collect(),
            // En portada: una sección por temporada visible que tenga productos.
            'secciones' => $portada ? Temporada::whereIn('id', Temporada::idsVisibles())->get()
                ->map(fn ($t) => ['t' => $t, 'productos' => $visibles()->where('temporada_id', $t->id)->inRandomOrder()->limit(8)->get()])
                ->filter(fn ($s) => $s['productos']->isNotEmpty())->values() : collect(),
            'ofertas' => $portada ? $enOferta($visibles())->inRandomOrder()->limit(8)->get() : collect(),
            'banners' => $portada
                ? Banner::where('activo', true)->orderBy('orden')
                    ->with(['producto' => fn ($p) => $p->where('activo', true)->where('visible_tienda', true),
                            'producto.articulos' => $conArticulos['articulos']])
                    ->get()
                : collect(),
        ]);
    }
}
