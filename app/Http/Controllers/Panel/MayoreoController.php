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
        $paquete = $request->input('tipo') === 'paquete';
        $datos = $request->validate([
            'tipo' => ['nullable', Rule::in(['escalon', 'paquete'])],
            'cantidad_minima' => ['required', 'numeric', 'gt:1', 'max:100000', $paquete ? 'integer' : 'numeric',
                Rule::unique('precios_mayoreo')->where('articulo_id', $articulo->id)->where('es_paquete', $paquete)],
            // Mayoreo: cada pieza debe costar menos que la normal. Oferta «N por $X»: el paquete debe costar menos que N piezas normales.
            'precio' => ['required', 'numeric', 'gt:0', 'lt:'.($paquete ? (float) $request->input('cantidad_minima') * (float) $articulo->precio : (float) $articulo->precio)],
        ], [
            'cantidad_minima.unique' => $paquete ? 'Ya hay una oferta con esa cantidad de piezas.' : 'Ya hay un precio de mayoreo desde esa cantidad.',
            'cantidad_minima.gt' => $paquete ? 'La oferta debe ser de 2 piezas o más.' : 'El mayoreo debe empezar en 2 o más.',
            'cantidad_minima.integer' => 'Las piezas del paquete deben ser un número entero.',
            'precio.gt' => 'El precio debe ser mayor a cero.',
            'precio.lt' => $paquete
                ? 'El paquete debe costar menos que comprar esas piezas sueltas ($'.number_format((float) $request->input('cantidad_minima') * (float) $articulo->precio, 2).').'
                : 'El precio de mayoreo debe ser menor al precio normal ($'.number_format($articulo->precio, 2).').',
        ]);
        unset($datos['tipo']);
        $datos['es_paquete'] = $paquete;
        $articulo->preciosMayoreo()->create($datos);

        return back()->with('ok', $paquete ? 'Oferta agregada.' : 'Precio de mayoreo agregado.')->with('abrir', $articulo->id);
    }

    public function destroy(PrecioMayoreo $precio)
    {
        $id = $precio->articulo_id;
        $precio->delete();

        return back()->with('ok', 'Precio de mayoreo quitado.')->with('abrir', $id);
    }
}
