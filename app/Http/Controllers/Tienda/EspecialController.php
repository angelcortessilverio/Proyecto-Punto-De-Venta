<?php

namespace App\Http\Controllers\Tienda;

use App\Http\Controllers\Controller;
use App\Models\ModeloEspecial;
use App\Models\PedidoEspecial;
use App\Models\Temporada;
use App\Services\PedidosEspeciales;
use Illuminate\Http\Request;
use InvalidArgumentException;

/** Pedidos especiales del cliente (chocolates de temporada, dulceros, arreglos…). */
class EspecialController extends Controller
{
    /** Formulario: modelos del catálogo de temporadas visibles (o sin temporada) + opción libre. */
    public function nuevo(Request $request)
    {
        $visibles = Temporada::idsVisibles();
        $modelos = ModeloEspecial::with('temporada')->where('activo', true)
            ->where(fn ($q) => $q->whereNull('temporada_id')->orWhereIn('temporada_id', $visibles))
            ->orderBy('nombre')->get();

        return view('tienda.especiales.nuevo', [
            'modelos' => $modelos,
            'elegido' => (int) $request->query('modelo'),
            'minimo' => now()->addDays(PedidoEspecial::DIAS_MINIMOS)->startOfDay(),
        ]);
    }

    public function store(Request $request, PedidosEspeciales $servicio)
    {
        $minimo = now()->addDays(PedidoEspecial::DIAS_MINIMOS)->startOfDay();
        $datos = $request->validate([
            'modelo_id' => ['nullable', 'exists:modelos_especiales,id'],
            'descripcion' => [$request->filled('modelo_id') ? 'nullable' : 'required', 'string', 'max:2000'],
            'cantidad' => ['required', 'integer', 'min:1', 'max:10000'],
            'dedicatoria' => ['nullable', 'string', 'max:255'],
            'fecha_entrega' => ['required', 'date', 'after_or_equal:'.$minimo->toDateTimeString()],
            'notas_cliente' => ['nullable', 'string', 'max:1000'],
            'imagen_referencia' => ['nullable', 'image', 'max:6144'],
        ], [
            'descripcion.required' => 'Describe lo que quieres o elige un modelo del catálogo.',
            'fecha_entrega.after_or_equal' => 'Los pedidos especiales se piden con al menos '.PedidoEspecial::DIAS_MINIMOS.' días de anticipación (desde el '.$minimo->format('d/m/Y').'). Para algo más urgente escríbenos por el chat.',
        ]);

        $modelo = ! empty($datos['modelo_id']) ? ModeloEspecial::where('activo', true)->find($datos['modelo_id']) : null;
        $datos['descripcion'] = trim(($modelo ? $modelo->nombre : 'Pedido libre').(! empty($datos['descripcion']) ? ': '.$datos['descripcion'] : ''));
        $datos['temporada_id'] = $modelo?->temporada_id;
        $datos['cliente_id'] = $request->user('cliente')->id;

        unset($datos['imagen_referencia']);
        if ($request->hasFile('imagen_referencia')) {
            $datos['imagen_referencia'] = $request->file('imagen_referencia')->store('especiales/referencias', 'publico');
        }
        $p = $servicio->solicitar($datos);

        return redirect()->route('tienda.especiales.show', $p)
            ->with('ok', "Recibimos tu solicitud {$p->folio}. Te enviaremos la cotización aquí; también te avisamos por el chat.");
    }

    public function show(Request $request, PedidoEspecial $especial)
    {
        abort_unless($especial->cliente_id === $request->user('cliente')->id, 404);
        $especial->load(['modelo', 'temporada', 'pagos']);

        return view('tienda.especiales.show', ['p' => $especial]);
    }

    public function responder(Request $request, PedidoEspecial $especial, PedidosEspeciales $servicio)
    {
        abort_unless($especial->cliente_id === $request->user('cliente')->id, 404);
        $acepta = $request->boolean('acepta');

        try {
            $servicio->responder($especial, $acepta);
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('ok', $acepta
            ? ((float) $especial->anticipo_requerido > 0
                ? 'Aceptaste la cotización. Pasa a la tienda a dejar tu anticipo de $'.number_format($especial->anticipo_requerido, 2).' para empezar a prepararlo.'
                : 'Aceptaste la cotización. ¡Empezamos a prepararlo!')
            : 'Rechazaste la cotización. Si quieres ajustar algo, escríbenos por el chat.');
    }
}
