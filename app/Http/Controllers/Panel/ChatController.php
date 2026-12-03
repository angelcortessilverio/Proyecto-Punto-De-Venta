<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Models\Conversacion;
use App\Models\Mensaje;
use Illuminate\Http\Request;

/** Bandeja de mensajes de clientes; la atiende cualquier empleado con sesión abierta. */
class ChatController extends Controller
{
    public function index(Request $request)
    {
        return view('panel.chat.index', ['inicial' => (int) $request->query('c')]);
    }

    /** Lista de conversaciones con no leídos (JSON, se refresca sola). */
    public function conversaciones()
    {
        $convs = Conversacion::with('cliente:id,nombre,telefono')
            ->withCount(['mensajes as no_leidos' => fn ($q) => $q->whereNull('usuario_id')->whereNull('leido_en')])
            ->whereNotNull('ultimo_mensaje_en')->orderByDesc('ultimo_mensaje_en')->limit(100)->get();

        $ultimos = Mensaje::whereIn('id', Mensaje::selectRaw('MAX(id)')->whereIn('conversacion_id', $convs->pluck('id'))->groupBy('conversacion_id'))
            ->get()->keyBy('conversacion_id');

        return response()->json(['conversaciones' => $convs->map(fn ($c) => [
            'id' => $c->id,
            'cliente' => $c->cliente->nombre,
            'telefono' => $c->cliente->telefono,
            'no_leidos' => $c->no_leidos,
            'ultimo' => \Illuminate\Support\Str::limit($ultimos[$c->id]->cuerpo ?? '', 60),
            'ultimo_de_tienda' => ($ultimos[$c->id]->usuario_id ?? null) !== null,
            'hora' => $c->ultimo_mensaje_en?->format('d/m H:i'),
        ])]);
    }

    /** Mensajes de una conversación desde ?desde=ID; marca como leídos los del cliente. */
    public function mensajes(Request $request, Conversacion $conversacion)
    {
        $leidos = Mensaje::where('conversacion_id', $conversacion->id)->whereNull('usuario_id')->whereNull('leido_en')->update(['leido_en' => now()]);
        if ($leidos > 0) {
            // Avisa a las demás pantallas del personal para que bajen su contador de pendientes.
            \App\Support\TiempoReal::panel('chat', ['conversacion' => $conversacion->id, 'leido' => true]);
        }

        $mensajes = Mensaje::with('usuario:id,nombre')->where('conversacion_id', $conversacion->id)
            ->where('id', '>', (int) $request->query('desde', 0))->orderBy('id')->limit(300)->get();

        $cliente = $conversacion->cliente;
        $pedidos = $cliente->pedidos()->whereIn('estado', ['pendiente', 'surtiendo', 'listo'])->get(['id', 'folio', 'estado']);

        return response()->json([
            'mensajes' => $mensajes->map->json(),
            'cliente' => ['nombre' => $cliente->nombre, 'telefono' => $cliente->telefono, 'correo' => $cliente->correo],
            'pedidos' => $pedidos->map(fn ($p) => ['folio' => $p->folio, 'estado' => $p->estado, 'url' => route('panel.pedidos.show', $p)]),
        ]);
    }

    public function responder(Request $request, Conversacion $conversacion)
    {
        $cuerpo = $request->validate(['cuerpo' => ['required', 'string', 'max:1000']])['cuerpo'];
        $m = $conversacion->escribir($cuerpo, $request->user()->id)->load('usuario:id,nombre');

        return response()->json(['mensaje' => $m->json()]);
    }

    /**
     * Avisos del menú (se consulta cada pocos segundos): mensajes sin leer
     * y pedidos pendientes por estado (en línea y especiales).
     */
    public function contador()
    {
        return response()->json([
            'pendientes' => Mensaje::whereNull('usuario_id')->whereNull('leido_en')->distinct()->count('conversacion_id'),
            'pedidos' => \App\Models\Pedido::whereIn('estado', ['pendiente', 'surtiendo', 'listo'])
                ->selectRaw('estado, count(*) n')->groupBy('estado')->pluck('n', 'estado'),
            'especiales' => \App\Models\PedidoEspecial::whereIn('estado', ['solicitado', 'cotizado', 'aceptado', 'en_preparacion', 'listo'])
                ->selectRaw('estado, count(*) n')->groupBy('estado')->pluck('n', 'estado'),
        ]);
    }
}
