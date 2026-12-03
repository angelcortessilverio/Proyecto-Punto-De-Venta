<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Models\Articulo;
use App\Models\PrecioMayoreo;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Precios de mayoreo por artículo (dueño o administrador). */
class MayoreoController extends Controller
{
    public function store(Request $request, Articulo $articulo)
    {
        $datos = $request->validate([
            'cantidad_minima' => ['required', 'numeric', 'gt:1', 'max:100000',
                Rule::unique('precios_mayoreo')->where('articulo_id', $articulo->id)],
            'precio' => ['required', 'numeric', 'min:0', 'lt:'.(float) $articulo->precio],
        ], [
            'cantidad_minima.unique' => 'Ya hay un precio de mayoreo desde esa cantidad.',
            'cantidad_minima.gt' => 'El mayoreo debe empezar en 2 o más.',
            'precio.lt' => 'El precio de mayoreo debe ser menor al precio normal ($'.number_format($articulo->precio, 2).').',
        ]);
        $articulo->preciosMayoreo()->create($datos);

        return back()->with('ok', 'Precio de mayoreo agregado.')->with('abrir', $articulo->id);
    }

    public function destroy(PrecioMayoreo $precio)
    {
        $id = $precio->articulo_id;
        $precio->delete();

        return back()->with('ok', 'Precio de mayoreo quitado.')->with('abrir', $id);
    }
}
