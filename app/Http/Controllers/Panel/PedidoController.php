<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Models\Pedido;
use App\Services\Caja;
use App\Services\Pedidos;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

class PedidoController extends Controller
{
    const PESTANAS = [
        'activos' => ['Por atender', [Pedido::PENDIENTE, Pedido::SURTIENDO, Pedido::LISTO]],
        'entregados' => ['Entregados', [Pedido::ENTREGADO]],
        'vencidos' => ['Vencidos', [Pedido::VENCIDO]],
        'cancelados' => ['Cancelados', [Pedido::CANCELADO]],
    ];

    public function index(Request $request)
    {
        $pestana = array_key_exists($request->query('ver'), self::PESTANAS) ? $request->query('ver') : 'activos';
        $q = trim((string) $request->query('q'));

        $pedidos = Pedido::with('cliente')->withCount('detalles')
            ->whereIn('estado', self::PESTANAS[$pestana][1])
            ->when($q !== '', fn ($c) => $c->where(fn ($w) => $w->where('folio', $q)
                ->orWhereHas('cliente', fn ($cl) => $cl->where('nombre', 'like', "%{$q}%")->orWhere('telefono', 'like', "%{$q}%"))))
            ->orderBy($pestana === 'activos' ? 'vence_en' : 'id', $pestana === 'activos' ? 'asc' : 'desc')
            ->paginate(25)->withQueryString();

        $conteos = Pedido::selectRaw('estado, count(*) as n')->groupBy('estado')->pluck('n', 'estado');

        return view('panel.pedidos.index', compact('pedidos', 'pestana', 'conteos', 'q') + ['pestanas' => self::PESTANAS]);
    }

    public function show(Pedido $pedido, Caja $caja)
    {
        $pedido->load(['cliente', 'detalles.articulo.producto', 'detalles.articulo.unidadMedida', 'historial.usuario', 'surtidor', 'venta']);

        return view('panel.pedidos.show', ['pedido' => $pedido, 'cajaAbierta' => (bool) $caja->abierta()]);
    }

    /** Escaneo para surtir (JSON). */
    public function surtir(Request $request, Pedido $pedido, Pedidos $pedidos)
    {
        $datos = $request->validate(['codigo' => ['required', 'string', 'max:50'], 'delta' => ['nullable', Rule::in([1, -1])]]);

        try {
            $d = $pedidos->surtir($pedido, $datos['codigo'], (float) ($datos['delta'] ?? 1));
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'detalle_id' => $d->id,
            'surtida' => (float) $d->cantidad_surtida,
            'message' => $d->articulo->producto->nombre.': '.(+$d->cantidad_surtida).' de '.(+$d->cantidad),
        ]);
    }

    public function listo(Pedido $pedido, Pedidos $pedidos)
    {
        try {
            $pedidos->marcarListo($pedido);
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('ok', "Pedido {$pedido->folio} listo para recoger.");
    }

    public function cobrar(Request $request, Pedido $pedido, Pedidos $pedidos)
    {
        $datos = $request->validate([
            'metodo_pago' => ['required', Rule::in(['efectivo', 'tarjeta', 'transferencia'])],
            'recibido' => ['nullable', 'numeric', 'min:0'],
        ]);

        try {
            $venta = $pedidos->cobrar($pedido, $datos['metodo_pago'], isset($datos['recibido']) ? (float) $datos['recibido'] : null);
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        $cambio = $venta->metodo_pago === 'efectivo' ? ' Cambio: $'.number_format($venta->cambio, 2).'.' : '';

        return back()->with('ok', "Pedido entregado y cobrado (venta {$venta->folio}).{$cambio}")->with('ticket', route('panel.ventas.ticket', $venta));
    }

    public function cancelar(Request $request, Pedido $pedido, Pedidos $pedidos)
    {
        $motivo = $request->validate(['motivo' => ['nullable', 'string', 'max:200']])['motivo'] ?? null;
        try {
            $pedidos->liberar($pedido, Pedido::CANCELADO, 'Cancelado en tienda'.($motivo ? ': '.$motivo : '.'));
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('ok', "Pedido {$pedido->folio} cancelado; se liberó el stock.");
    }
}
