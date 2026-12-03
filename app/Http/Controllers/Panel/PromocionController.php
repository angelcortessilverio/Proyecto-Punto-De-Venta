<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Models\Articulo;
use App\Models\Promocion;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Promociones y descuentos con vigencia (dueño o administrador). */
class PromocionController extends Controller
{
    public function index()
    {
        $todas = Promocion::with(['articulo.producto', 'articulo.unidadMedida'])->latest('id')->get();

        return view('panel.promociones.index', [
            'vigentes' => $todas->filter->vigente,
            'proximas' => $todas->filter(fn ($p) => $p->activo && $p->inicia > now()),
            'terminadas' => $todas->filter(fn ($p) => ! $p->activo || ($p->termina && $p->termina < now()))->take(30),
            // Solo los que ya venían elegidos (si el formulario regresó con error); el resto se busca al escribir.
            'elegidos' => Articulo::with(['producto', 'unidadMedida'])->whereIn('id', (array) old('articulos', []))->get()
                ->map(fn ($a) => ['id' => $a->id, 'nombre' => $a->producto->nombre, 'um' => $a->unidadMedida->nombre,
                    'codigo' => $a->codigo_barras, 'precio' => (float) $a->precio])->values(),
        ]);
    }

    public function store(Request $request)
    {
        $datos = $request->validate([
            'articulos' => ['required', 'array', 'min:1'],
            'articulos.*' => ['exists:articulos,id'],
            'tipo' => ['required', Rule::in(['porcentaje', 'precio'])],
            'valor' => ['required', 'numeric', 'gt:0', $request->input('tipo') === 'porcentaje' ? 'max:90' : 'max:100000'],
            'etiqueta' => ['nullable', 'string', 'max:60'],
            'inicia' => ['required', 'date'],
            'termina' => ['nullable', 'date', 'after:inicia'],
        ], [
            'articulos.required' => 'Elige al menos un artículo.',
            'valor.max' => 'El descuento por porcentaje es de máximo 90%.',
            'termina.after' => 'La fecha de fin debe ser después del inicio.',
        ]);

        $inicia = Carbon::parse($datos['inicia']);
        $termina = isset($datos['termina']) ? Carbon::parse($datos['termina']) : null;
        $errores = [];

        foreach ($datos['articulos'] as $id) {
            $a = Articulo::with('producto')->find($id);
            if ($datos['tipo'] === 'precio' && (float) $datos['valor'] >= (float) $a->precio) {
                $errores[] = "{$a->producto->nombre}: el precio especial debe ser menor a \${$a->precio}.";
                continue;
            }
            // No se permiten dos promociones activas que se crucen en fechas para el mismo artículo.
            $choca = Promocion::where('articulo_id', $id)->where('activo', true)
                ->where(fn ($q) => $q->whereNull('termina')->orWhere('termina', '>=', $inicia))
                ->when($termina, fn ($q) => $q->where('inicia', '<=', $termina))
                ->exists();
            if ($choca) {
                $errores[] = "{$a->producto->nombre}: ya tiene una promoción en esas fechas.";
                continue;
            }
            Promocion::create([
                'articulo_id' => $id, 'tipo' => $datos['tipo'], 'valor' => $datos['valor'],
                'etiqueta' => $datos['etiqueta'] ?? null, 'inicia' => $inicia, 'termina' => $termina, 'activo' => true,
            ]);
        }

        $creadas = count($datos['articulos']) - count($errores);
        $r = back();
        if ($creadas) {
            $r = $r->with('ok', "Promoción aplicada a {$creadas} artículo(s).");
        }

        return $errores ? $r->withInput()->with('error', implode(' ', $errores)) : $r;
    }

    /** Cambia tipo, valor, etiqueta o fechas de una promoción (el artículo no cambia). */
    public function update(Request $request, Promocion $promocion)
    {
        $datos = $request->validate([
            'tipo' => ['required', Rule::in(['porcentaje', 'precio'])],
            'valor' => ['required', 'numeric', 'gt:0', $request->input('tipo') === 'porcentaje' ? 'max:90' : 'max:100000'],
            'etiqueta' => ['nullable', 'string', 'max:60'],
            'inicia' => ['required', 'date'],
            'termina' => ['nullable', 'date', 'after:inicia'],
        ], [
            'valor.max' => 'El descuento por porcentaje es de máximo 90%.',
            'termina.after' => 'La fecha de fin debe ser después del inicio.',
        ]);

        $a = $promocion->articulo;
        if ($datos['tipo'] === 'precio' && (float) $datos['valor'] >= (float) $a->precio) {
            return back()->with('error', "El precio especial debe ser menor a \${$a->precio}.")->with('editar', $promocion->id);
        }

        $inicia = Carbon::parse($datos['inicia']);
        $termina = isset($datos['termina']) ? Carbon::parse($datos['termina']) : null;
        $choca = Promocion::where('articulo_id', $a->id)->whereKeyNot($promocion->id)->where('activo', true)
            ->where(fn ($q) => $q->whereNull('termina')->orWhere('termina', '>=', $inicia))
            ->when($termina, fn ($q) => $q->where('inicia', '<=', $termina))
            ->exists();
        if ($choca) {
            return back()->with('error', 'Ese artículo ya tiene otra promoción en esas fechas.')->with('editar', $promocion->id);
        }

        $promocion->update(['tipo' => $datos['tipo'], 'valor' => $datos['valor'], 'etiqueta' => $datos['etiqueta'] ?? null,
            'inicia' => $inicia, 'termina' => $termina, 'activo' => true]);

        return back()->with('ok', 'Promoción actualizada.');
    }

    /** Termina la promoción ahora (no se borra, queda en el historial). */
    public function terminar(Promocion $promocion)
    {
        $promocion->update(['activo' => false, 'termina' => $promocion->termina && $promocion->termina < now() ? $promocion->termina : now()]);

        return back()->with('ok', 'Promoción terminada.');
    }
}
