<?php

namespace App\Http\Controllers\Tienda;

use App\Http\Controllers\Controller;
use App\Models\Articulo;
use App\Services\Carrito;
use App\Services\Pedidos;
use Illuminate\Http\Request;
use InvalidArgumentException;

class CarritoController extends Controller
{
    public function index(Carrito $carrito)
    {
        $renglones = $carrito->renglones();

        return view('tienda.carrito', [
            'renglones' => $renglones,
            'total' => $renglones->sum('subtotal'),
        ]);
    }

    public function agregar(Request $request, Carrito $carrito)
    {
        $datos = $request->validate([
            'articulo_id' => ['required', 'exists:articulos,id'],
            'cantidad' => ['required', 'numeric', 'gt:0', 'max:1000'],
        ]);
        $a = Articulo::with('producto')->findOrFail($datos['articulo_id']);
        $carrito->sumar($a->id, (float) $datos['cantidad']);

        $msg = "Agregaste {$a->producto->nombre} al carrito.";
        if ($request->expectsJson()) {
            return response()->json(['message' => $msg, 'piezas' => $carrito->piezas()]);
        }

        return back()->with('ok', $msg);
    }

    public function actualizar(Request $request, Carrito $carrito)
    {
        $datos = $request->validate(['cantidades' => ['array'], 'cantidades.*' => ['numeric', 'min:0', 'max:1000']]);
        foreach ($datos['cantidades'] ?? [] as $id => $cant) {
            $carrito->poner((int) $id, (float) $cant);
        }

        if ($request->expectsJson()) {
            // El servidor confirma los importes (mismas reglas que al confirmar el pedido).
            $renglones = $carrito->renglones();

            return response()->json([
                'piezas' => $carrito->piezas(),
                'total' => round($renglones->sum('subtotal'), 2),
                'renglones' => $renglones->map(fn ($r) => ['id' => $r->articulo->id, 'precio' => $r->precio, 'subtotal' => $r->subtotal])->values(),
            ]);
        }

        return back()->with('ok', 'Carrito actualizado.');
    }

    public function quitar(int $articulo, Carrito $carrito)
    {
        $carrito->poner($articulo, 0);

        return back();
    }

    /** Convierte el carrito en pedido (requiere sesión de cliente). */
    public function confirmar(Request $request, Carrito $carrito, Pedidos $pedidos)
    {
        $notas = $request->validate(['notas' => ['nullable', 'string', 'max:500']])['notas'] ?? null;

        try {
            $pedido = $pedidos->crear($request->user('cliente'), $carrito->todo(), $notas);
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        $carrito->vaciar();

        return redirect()->route('tienda.pedidos.show', $pedido)
            ->with('ok', "¡Listo! Tu pedido {$pedido->folio} quedó apartado. Pasa a recogerlo y pagarlo antes de que venza.");
    }
}
