<?php

namespace App\Http\Controllers\Tienda;

use App\Http\Controllers\Controller;
use App\Models\Conversacion;
use App\Models\Mensaje;
use Illuminate\Http\Request;

/** Chat del cliente con la tienda (JSON; lo usa la burbuja de chat). */
class ChatController extends Controller
{
    /** Mensajes nuevos desde ?desde=ID. Con ?abierto=1 marca como leídos los de la tienda. */
    public function mensajes(Request $request)
    {
        $conv = Conversacion::where('cliente_id', $request->user('cliente')->id)->first();
        if (! $conv) {
            return response()->json(['mensajes' => [], 'no_leidos' => 0]);
        }

        if ($request->boolean('abierto')) {
            Mensaje::where('conversacion_id', $conv->id)->whereNotNull('usuario_id')->whereNull('leido_en')->update(['leido_en' => now()]);
        }

        $mensajes = Mensaje::with('usuario:id,nombre')->where('conversacion_id', $conv->id)
            ->where('id', '>', (int) $request->query('desde', 0))->orderBy('id')->limit(200)->get();

        return response()->json([
            // Al cliente no se le dice qué empleado contestó: responde "la tienda".
            'mensajes' => $mensajes->map(fn ($m) => ['autor' => null] + $m->json()),
            'no_leidos' => Mensaje::where('conversacion_id', $conv->id)->whereNotNull('usuario_id')->whereNull('leido_en')->count(),
        ]);
    }

    public function enviar(Request $request)
    {
        $cuerpo = $request->validate(['cuerpo' => ['required', 'string', 'max:1000']])['cuerpo'];
        $conv = Conversacion::firstOrCreate(['cliente_id' => $request->user('cliente')->id], ['creado_en' => now()]);
        $m = $conv->escribir($cuerpo, null);

        return response()->json(['mensaje' => ['autor' => null] + $m->json()]);
    }
}
