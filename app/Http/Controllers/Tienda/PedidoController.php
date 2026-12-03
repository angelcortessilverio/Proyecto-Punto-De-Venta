<?php

namespace App\Http\Controllers\Tienda;

use App\Http\Controllers\Controller;
use App\Models\Pedido;
use App\Services\Pedidos;
use Illuminate\Http\Request;
use InvalidArgumentException;

/** "Mis pedidos" del cliente. */
class PedidoController extends Controller
{
    public function index(Request $request)
    {
        return view('tienda.pedidos.index', [
            'especiales' => \App\Models\PedidoEspecial::with('modelo')->where('cliente_id', $request->user('cliente')->id)->latest('id')->limit(20)->get(),
            'pedidos' => $request->user('cliente')->pedidos()->with(['detalles.articulo.producto', 'detalles.articulo.unidadMedida'])->withCount('detalles')->latest('id')->paginate(15),
        ]);
    }

    public function show(Request $request, Pedido $pedido)
    {
        $this->esSuyo($request, $pedido);
        $pedido->load(['detalles.articulo.producto', 'detalles.articulo.unidadMedida', 'historial']);

        return view('tienda.pedidos.show', ['pedido' => $pedido]);
    }

    public function cancelar(Request $request, Pedido $pedido, Pedidos $pedidos)
    {
        $this->esSuyo($request, $pedido);
        if ($pedido->estado !== Pedido::PENDIENTE) {
            return back()->with('error', 'Tu pedido ya se está surtiendo; para cancelarlo comunícate con la tienda.');
        }
        $pedidos->liberar($pedido, Pedido::CANCELADO, 'Cancelado por el cliente.');

        return back()->with('ok', 'Pedido cancelado.');
    }

    public function reactivar(Request $request, Pedido $pedido, Pedidos $pedidos)
    {
        $this->esSuyo($request, $pedido);
        try {
            $pedidos->reactivar($pedido);
        } catch (InvalidArgumentException $e) {
            return back()->with('error', 'No se pudo reactivar: '.$e->getMessage());
        }

        return back()->with('ok', 'Pedido reactivado: tienes otras 24 horas para recogerlo.');
    }

    private function esSuyo(Request $request, Pedido $pedido): void
    {
        abort_unless($pedido->cliente_id === $request->user('cliente')->id, 404);
    }
}
