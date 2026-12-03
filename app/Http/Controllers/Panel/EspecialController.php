<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Models\ModeloEspecial;
use App\Models\PagoEspecial;
use App\Models\PedidoEspecial;
use App\Models\Temporada;
use App\Services\Caja;
use App\Services\PedidosEspeciales;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

/** Pedidos especiales en el panel: cotizar, cobrar anticipo, preparar y entregar. */
class EspecialController extends Controller
{
    const PESTANAS = [
        'nuevos' => ['Por cotizar', [PedidoEspecial::SOLICITADO]],
        'cotizados' => ['Esperando al cliente', [PedidoEspecial::COTIZADO, PedidoEspecial::ACEPTADO]],
        'preparacion' => ['En preparación', [PedidoEspecial::EN_PREPARACION]],
        'listos' => ['Listos', [PedidoEspecial::LISTO]],
        'cerrados' => ['Entregados / cancelados', [PedidoEspecial::ENTREGADO, PedidoEspecial::CANCELADO, PedidoEspecial::RECHAZADO]],
    ];

    public function index(Request $request)
    {
        $pestana = array_key_exists($request->query('ver'), self::PESTANAS) ? $request->query('ver') : 'nuevos';
        $pedidos = PedidoEspecial::with(['cliente', 'modelo', 'temporada'])->whereIn('estado', self::PESTANAS[$pestana][1])
            ->orderBy('fecha_entrega', $pestana === 'cerrados' ? 'desc' : 'asc')->paginate(30)->withQueryString();

        // Agenda: lo que hay que entregar los próximos 14 días (ya aceptado).
        $agenda = PedidoEspecial::with('cliente')
            ->whereIn('estado', [PedidoEspecial::ACEPTADO, PedidoEspecial::EN_PREPARACION, PedidoEspecial::LISTO])
            ->whereBetween('fecha_entrega', [today(), today()->addDays(14)->endOfDay()])
            ->orderBy('fecha_entrega')->get()->groupBy(fn ($p) => $p->fecha_entrega->toDateString());

        $conteos = PedidoEspecial::selectRaw('estado, count(*) as n')->groupBy('estado')->pluck('n', 'estado');

        return view('panel.especiales.index', compact('pedidos', 'pestana', 'agenda', 'conteos') + ['pestanas' => self::PESTANAS]);
    }

    public function create()
    {
        return view('panel.especiales.crear', [
            'modelos' => ModeloEspecial::with('temporada')->where('activo', true)->orderBy('nombre')->get(),
            'temporadas' => Temporada::orderBy('nombre')->get(),
        ]);
    }

    /** Pedido levantado en el local o por teléfono (sin cuenta de cliente). */
    public function store(Request $request, PedidosEspeciales $servicio)
    {
        $datos = $request->validate([
            'contacto_nombre' => ['required', 'string', 'max:120'],
            'contacto_telefono' => ['required', 'string', 'max:20'],
            'modelo_id' => ['nullable', 'exists:modelos_especiales,id'],
            'temporada_id' => ['nullable', 'exists:temporadas,id'],
            'descripcion' => ['required', 'string', 'max:2000'],
            'cantidad' => ['required', 'integer', 'min:1', 'max:10000'],
            'dedicatoria' => ['nullable', 'string', 'max:255'],
            'fecha_entrega' => ['required', 'date', 'after:now'],
            'notas_cliente' => ['nullable', 'string', 'max:1000'],
            'imagen_referencia' => ['nullable', 'image', 'max:6144'],
        ]);
        if (! empty($datos['modelo_id']) && empty($datos['temporada_id'])) {
            $datos['temporada_id'] = ModeloEspecial::find($datos['modelo_id'])->temporada_id;
        }
        unset($datos['imagen_referencia']);
        if ($request->hasFile('imagen_referencia')) {
            $datos['imagen_referencia'] = $request->file('imagen_referencia')->store('especiales/referencias', 'publico');
        }
        $p = $servicio->solicitar($datos);

        return redirect()->route('panel.especiales.show', $p)->with('ok', "Pedido especial {$p->folio} registrado. Ahora cotízalo.");
    }

    public function show(PedidoEspecial $especial, Caja $caja)
    {
        $especial->load(['cliente', 'modelo', 'temporada', 'cotizador', 'pagos.usuario']);

        return view('panel.especiales.show', ['p' => $especial, 'cajaAbierta' => (bool) $caja->abierta()]);
    }

    public function cotizar(Request $request, PedidoEspecial $especial, PedidosEspeciales $servicio)
    {
        $datos = $request->validate([
            'precio_total' => ['required', 'numeric', 'gt:0'],
            'anticipo_requerido' => ['required', 'numeric', 'min:0'],
            'notas_tienda' => ['nullable', 'string', 'max:1000'],
            'fecha_entrega' => ['nullable', 'date'],
        ]);

        return $this->intentar(fn () => $servicio->cotizar($especial, (float) $datos['precio_total'], (float) $datos['anticipo_requerido'],
            $datos['notas_tienda'] ?? null, $datos['fecha_entrega'] ?? null), 'Cotización enviada. El cliente la verá en “Mis pedidos”.');
    }

    /** El personal registra la respuesta del cliente (por teléfono, chat o en persona). */
    public function responder(Request $request, PedidoEspecial $especial, PedidosEspeciales $servicio)
    {
        $acepta = $request->validate(['acepta' => ['required', 'boolean']])['acepta'];

        return $this->intentar(fn () => $servicio->responder($especial, (bool) $acepta), $acepta ? 'Cotización aceptada.' : 'Cotización rechazada.');
    }

    public function pagar(Request $request, PedidoEspecial $especial, PedidosEspeciales $servicio)
    {
        $datos = $request->validate([
            'monto' => ['required', 'numeric', 'gt:0'],
            'metodo_pago' => ['required', Rule::in(['efectivo', 'tarjeta', 'transferencia'])],
            'recibido' => ['nullable', 'numeric', 'min:0'],
        ]);

        try {
            $pago = $servicio->pagar($especial, (float) $datos['monto'], $datos['metodo_pago'], isset($datos['recibido']) ? (float) $datos['recibido'] : null);
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        $cambio = $pago->metodo_pago === 'efectivo' && $pago->cambio > 0 ? ' Cambio: $'.number_format($pago->cambio, 2).'.' : '';

        return back()->with('ok', PagoEspecial::TIPOS[$pago->tipo]." registrado ({$pago->folio}).{$cambio}")
            ->with('ticket', route('panel.especiales.ticket', $pago));
    }

    public function listo(PedidoEspecial $especial, PedidosEspeciales $servicio)
    {
        return $this->intentar(fn () => $servicio->marcarListo($especial), 'Pedido listo para entregar.');
    }

    public function entregar(PedidoEspecial $especial, PedidosEspeciales $servicio)
    {
        return $this->intentar(fn () => $servicio->entregar($especial), 'Pedido entregado.');
    }

    public function cancelar(Request $request, PedidoEspecial $especial, PedidosEspeciales $servicio)
    {
        $datos = $request->validate(['motivo' => ['nullable', 'string', 'max:200'], 'devolver' => ['nullable', 'boolean']]);

        try {
            $pago = $servicio->cancelar($especial, $datos['motivo'] ?? null, $request->boolean('devolver'));
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        $r = back()->with('ok', 'Pedido especial cancelado.'.($pago ? ' Se registró la devolución de $'.number_format(abs($pago->monto), 2).'.' : ''));

        return $pago ? $r->with('ticket', route('panel.especiales.ticket', $pago)) : $r;
    }

    public function ticket(PagoEspecial $pago)
    {
        $pago->load(['pedido.cliente', 'pedido.modelo', 'usuario']);

        return view('panel.especiales.ticket', ['pago' => $pago, 'p' => $pago->pedido]);
    }

    private function intentar(callable $accion, string $ok)
    {
        try {
            $accion();
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('ok', $ok);
    }
}
