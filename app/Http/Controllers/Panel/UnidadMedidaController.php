<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Models\Articulo;
use App\Models\UnidadMedida;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Administración de las unidades de medida (Pieza, Kilogramo, Bolsa…). Solo administrador. */
class UnidadMedidaController extends Controller
{
    public function index()
    {
        $contiene = Articulo::selectRaw('contiene_unidad_id, count(*) n')->whereNotNull('contiene_unidad_id')->groupBy('contiene_unidad_id')->pluck('n', 'contiene_unidad_id');

        return view('panel.unidades.index', [
            'unidades' => UnidadMedida::withCount('articulos')->orderBy('nombre')->get(),
            'contiene' => $contiene,
        ]);
    }

    public function store(Request $request)
    {
        UnidadMedida::create($this->validar($request) + ['activo' => true]);

        return back()->with('ok', 'Unidad de medida creada.');
    }

    public function update(Request $request, UnidadMedida $unidad)
    {
        $unidad->update($this->validar($request, $unidad) + ['activo' => $request->boolean('activo')]);

        return back()->with('ok', 'Unidad de medida actualizada.');
    }

    public function destroy(UnidadMedida $unidad)
    {
        if ($unidad->articulos()->exists() || Articulo::where('contiene_unidad_id', $unidad->id)->exists()) {
            return back()->with('error', "«{$unidad->nombre}» está en uso por artículos; desactívala en lugar de borrarla.");
        }
        $unidad->delete();

        return back()->with('ok', 'Unidad de medida borrada.');
    }

    private function validar(Request $request, ?UnidadMedida $unidad = null): array
    {
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:50', Rule::unique('unidades_medida', 'nombre')->ignore($unidad?->id)],
            'abreviatura' => ['required', 'string', 'max:10', Rule::unique('unidades_medida', 'abreviatura')->ignore($unidad?->id)],
        ]);

        $nombre = trim($datos['nombre']);
        $repetida = UnidadMedida::whereRaw('LOWER(nombre) = ?', [mb_strtolower($nombre)])->when($unidad, fn ($q) => $q->where('id', '!=', $unidad->id))->exists();
        if ($repetida) {
            throw ValidationException::withMessages(['nombre' => 'Ya existe una unidad con ese nombre.']);
        }

        return ['nombre' => $nombre, 'abreviatura' => trim($datos['abreviatura'])];
    }
}
