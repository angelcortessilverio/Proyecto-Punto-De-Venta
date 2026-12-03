<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Models\CorteCaja;
use App\Models\Rol;
use App\Models\SolicitudCorte;
use App\Models\Usuario;
use App\Services\Caja;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use InvalidArgumentException;

class CajaController extends Controller
{
    public function index(Caja $caja)
    {
        $corte = $caja->abierta()?->load('abiertoPor');

        return view('panel.caja.index', [
            'corte' => $corte,
            'resumen' => $corte ? $caja->resumen($corte) : null,
            'pendiente' => $corte ? $caja->solicitudPendiente($corte)?->load('solicitante') : null,
            'rechazada' => $corte ? SolicitudCorte::with('resolutor')->where('corte_id', $corte->id)
                ->where('estado', SolicitudCorte::RECHAZADA)->latest('id')->first() : null,
        ]);
    }

    /** El empleado envía la solicitud de corte para que un encargado la autorice a distancia. */
    public function solicitar(Request $request, Caja $caja)
    {
        $datos = $request->validate([
            'efectivo_contado' => ['required', 'numeric', 'min:0'],
            'notas' => ['nullable', 'string', 'max:500'],
        ]);
        $corte = $caja->abierta() ?? abort(404);

        try {
            $caja->solicitar($corte, (float) $datos['efectivo_contado'], $datos['notas'] ?? null);
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('ok', 'Solicitud enviada. Un encargado la verá en su panel; mientras tanto no se puede vender.');
    }

    public function retirar(Request $request, SolicitudCorte $solicitud, Caja $caja)
    {
        abort_unless($solicitud->solicitado_por === $request->user()->id || $request->user()->tieneNivel(Rol::ENCARGADO), 403);
        $caja->retirar($solicitud);

        return back()->with('ok', 'Solicitud retirada. La caja sigue abierta y puedes vender o volver a contar.');
    }

    /** Encargado o superior: solicitudes por atender e historial reciente. */
    public function solicitudes(Caja $caja)
    {
        $pendientes = SolicitudCorte::with(['solicitante', 'corte.abiertoPor'])->where('estado', SolicitudCorte::PENDIENTE)->latest('id')->get();

        return view('panel.caja.solicitudes', [
            'pendientes' => $pendientes,
            'resumenes' => $pendientes->mapWithKeys(fn ($s) => [$s->id => $caja->resumen($s->corte)]),
            'recientes' => SolicitudCorte::with(['solicitante', 'resolutor'])->where('estado', '!=', SolicitudCorte::PENDIENTE)
                ->latest('id')->limit(15)->get(),
        ]);
    }

    public function resolver(Request $request, SolicitudCorte $solicitud, Caja $caja)
    {
        $datos = $request->validate([
            'decision' => ['required', 'in:autorizar,rechazar'],
            'notas_encargado' => [$request->input('decision') === 'rechazar' ? 'required' : 'nullable', 'string', 'max:500'],
        ], ['notas_encargado.required' => 'Escribe por qué rechazas el corte, para que el empleado sepa qué revisar.']);

        try {
            $caja->resolver($solicitud, $datos['decision'] === 'autorizar', $request->user(), $datos['notas_encargado'] ?? null);
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return $datos['decision'] === 'autorizar'
            ? redirect()->route('panel.caja.corte', $solicitud->corte_id)->with('ok', 'Corte autorizado y caja cerrada.')
            : back()->with('ok', 'Corte rechazado. La caja sigue abierta y el empleado verá tus notas.');
    }

    public function abrir(Request $request, Caja $caja)
    {
        $datos = $request->validate(['fondo_inicial' => ['required', 'numeric', 'min:0']]);

        try {
            $caja->abrir((float) $datos['fondo_inicial']);
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('panel.venta')->with('ok', 'Caja abierta. ¡A vender!');
    }

    public function cerrar(Request $request, Caja $caja)
    {
        $yo = $request->user();
        $requiereAutorizacion = ! $yo->tieneNivel(Rol::ENCARGADO);

        $datos = $request->validate([
            'efectivo_contado' => ['required', 'numeric', 'min:0'],
            'notas' => ['nullable', 'string', 'max:500'],
            'autoriza_usuario' => [$requiereAutorizacion ? 'required' : 'nullable', 'string'],
            'autoriza_password' => [$requiereAutorizacion ? 'required' : 'nullable', 'string'],
        ], [
            'autoriza_usuario.required' => 'Un encargado debe escribir su usuario para autorizar el corte.',
            'autoriza_password.required' => 'Falta la contraseña del encargado.',
        ]);

        $autoriza = $yo;
        if ($requiereAutorizacion) {
            $autoriza = Usuario::where('usuario', $datos['autoriza_usuario'])->where('activo', true)->first();
            if (! $autoriza || ! Hash::check($datos['autoriza_password'], $autoriza->password) || ! $autoriza->tieneNivel(Rol::ENCARGADO)) {
                return back()->withInput($request->except('autoriza_password'))
                    ->withErrors(['autoriza_usuario' => 'La autorización no es válida: debe ser un encargado, el dueño o el administrador.']);
            }
        }

        $corte = $caja->abierta();
        if (! $corte) {
            return redirect()->route('panel.caja')->with('error', 'No hay caja abierta.');
        }

        try {
            $corte = $caja->cerrar($corte, (float) $datos['efectivo_contado'], $autoriza, $datos['notas'] ?? null);
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('panel.caja.corte', $corte)->with('ok', 'Corte de caja realizado.');
    }

    public function cortes()
    {
        return view('panel.caja.cortes', [
            'cortes' => CorteCaja::with(['abiertoPor', 'cerradoPor', 'autorizadoPor'])->latest('id')->paginate(20),
        ]);
    }

    public function corte(Request $request, CorteCaja $corte, Caja $caja)
    {
        $this->puedeVerCorte($request, $corte);
        $corte->load(['abiertoPor', 'cerradoPor', 'autorizadoPor']);

        return view('panel.caja.corte', ['corte' => $corte, 'resumen' => $caja->resumen($corte)]);
    }

    /** Ticket del corte en formato de rollo para la impresora de tickets. */
    public function ticket(Request $request, CorteCaja $corte, Caja $caja)
    {
        $this->puedeVerCorte($request, $corte);
        $corte->load(['abiertoPor', 'cerradoPor', 'autorizadoPor']);

        return view('panel.caja.ticket', ['corte' => $corte, 'resumen' => $caja->resumen($corte)]);
    }

    /** Encargado o superior ven cualquier corte; un empleado solo los que abrió o cerró él. */
    private function puedeVerCorte(Request $request, CorteCaja $corte): void
    {
        $u = $request->user();
        abort_unless(
            $u->tieneNivel(Rol::ENCARGADO) || in_array($u->id, [$corte->abierto_por, $corte->cerrado_por], true),
            403, 'Solo puedes ver los cortes de tu turno.'
        );
    }
}
