<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Models\Articulo;
use App\Models\Venta;
use App\Services\Caja;
use App\Services\Ventas;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

class VentaController extends Controller
{
    /** Pantalla de mostrador. */
    public function mostrador(Caja $caja)
    {
        if (! $caja->abierta()) {
            return redirect()->route('panel.caja')->with('error', 'Abre la caja antes de vender.');
        }
        if ($caja->solicitudPendiente($caja->abierta())) {
            return redirect()->route('panel.caja')->with('error', 'Hay un corte esperando autorización; no se puede vender hasta que se resuelva.');
        }

        return view('panel.ventas.mostrador');
    }

    /** Busca por código exacto o por nombre (para dulces sin código). */
    public function buscar(Request $request)
    {
        $q = trim((string) $request->query('q'));
        if ($q === '') {
            return response()->json(['resultados' => []]);
        }

        $base = Articulo::with(['producto', 'unidadMedida', 'preciosMayoreo', 'promocionVigente', 'contiene.unidadMedida', 'unidadContenida'])->where('activo', true)
            ->whereHas('producto', fn ($p) => $p->where('activo', true));

        $exacto = (clone $base)->where('codigo_barras', $q)->first();
        if ($exacto && $exacto->solo_en_linea) {
            return response()->json(['exacto' => false, 'resultados' => [], 'aviso' => "{$exacto->producto->nombre} solo se vende en línea."]);
        }
        $lista = $exacto ? collect([$exacto]) : (clone $base)->where('solo_en_linea', false)
            ->whereHas('producto', fn ($p) => $p->where('nombre', 'like', "%{$q}%"))
            ->limit(12)->get();

        return response()->json([
            'exacto' => (bool) $exacto,
            'resultados' => $lista->map(fn (Articulo $a) => [
                'id' => $a->id,
                'codigo' => $a->codigo_barras,
                'nombre' => $a->producto->nombre,
                'imagen' => $a->producto->imagen ? asset('uploads/'.$a->producto->imagen) : null,
                'um' => $a->unidadMedida->nombre.($a->contenidoTexto() ? ' ('.$a->contenidoTexto().')' : ''),
                'precio' => $a->precioVigente(),
                'precio_normal' => (float) $a->precio,
                'promo' => $a->promocionVigente?->etiqueta ?: $a->promocionVigente?->descripcion,
                'mayoreo' => $a->mayoreoJson(),
                'paquetes' => $a->paquetesJson(),
                'disponible' => $a->stock_disponible,
                'a_granel' => (bool) $a->a_granel,
                'contenido' => $a->a_granel && $a->cantidad_contenida && $a->unidadContenidaNombre()
                    ? ['n' => (float) $a->cantidad_contenida, 'u' => $a->unidadContenidaNombre()] : null,
            ])->values(),
        ]);
    }

    public function store(Request $request, Ventas $ventas)
    {
        $datos = $request->validate([
            'renglones' => ['required', 'array', 'min:1'],
            'renglones.*.articulo_id' => ['required', 'integer'],
            'renglones.*.cantidad' => ['required', 'numeric', 'gt:0'],
            'renglones.*.monto' => ['nullable', 'numeric', 'gt:0', 'max:100000'],
            'metodo_pago' => ['required', Rule::in(['efectivo', 'tarjeta', 'transferencia'])],
            'recibido' => ['nullable', 'numeric', 'min:0'],
        ]);

        try {
            $venta = $ventas->mostrador($datos['renglones'], $datos['metodo_pago'],
                isset($datos['recibido']) ? (float) $datos['recibido'] : null);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'folio' => $venta->folio,
            'total' => (float) $venta->total,
            'cambio' => (float) $venta->cambio,
            'ticket' => route('panel.ventas.ticket', $venta),
        ]);
    }

    /** Ventas del día (reporte). */
    public function index(Request $request)
    {
        $fecha = $request->filled('fecha') ? Carbon::parse($request->query('fecha')) : today();

        $ventas = Venta::with(['usuario', 'pedido'])->withCount('detalles')
            ->whereDate('fecha', $fecha)->latest('id')->get();
        $validas = $ventas->where('estado', 'completada');

        $masVendidos = \App\Models\VentaDetalle::query()
            ->join('ventas', 'ventas.id', '=', 'venta_detalles.venta_id')
            ->join('articulos', 'articulos.id', '=', 'venta_detalles.articulo_id')
            ->join('productos', 'productos.id', '=', 'articulos.producto_id')
            ->join('unidades_medida', 'unidades_medida.id', '=', 'articulos.unidad_medida_id')
            ->where('ventas.estado', 'completada')->whereDate('ventas.fecha', $fecha)
            ->groupBy('productos.nombre', 'unidades_medida.abreviatura')
            ->selectRaw('productos.nombre, unidades_medida.abreviatura as um, SUM(venta_detalles.cantidad) as cantidad, SUM(venta_detalles.subtotal) as total')
            ->orderByDesc('total')->limit(10)->get();

        return view('panel.ventas.index', [
            'fecha' => $fecha,
            'ventas' => $ventas,
            'total' => $validas->sum('total'),
            'porMetodo' => $validas->groupBy('metodo_pago')->map->sum('total'),
            'masVendidos' => $masVendidos,
        ]);
    }

    /** Detalle de la venta para mostrar en ventana emergente. */
    public function detalle(Venta $venta)
    {
        $venta->load(['detalles.articulo.producto', 'detalles.articulo.unidadMedida', 'usuario', 'pedido.cliente', 'corte']);

        return view('panel.ventas._detalle', ['venta' => $venta]);
    }

    public function ticket(Venta $venta)
    {
        $venta->load(['detalles.articulo.producto', 'detalles.articulo.unidadMedida', 'usuario']);

        return view('panel.ventas.ticket', ['venta' => $venta]);
    }

    public function cancelar(Request $request, Venta $venta, Ventas $ventas)
    {
        $motivo = $request->validate(['motivo' => ['nullable', 'string', 'max:200']])['motivo'] ?? null;

        try {
            $ventas->cancelar($venta, $motivo);
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('ok', "Venta {$venta->folio} cancelada; la mercancía regresó al stock.");
    }
}
