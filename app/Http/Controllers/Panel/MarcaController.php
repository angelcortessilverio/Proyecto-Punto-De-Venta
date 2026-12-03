<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Models\Marca;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class MarcaController extends Controller
{
    public function store(Request $request)
    {
        $nombre = $request->validate(['nombre' => ['required', 'string', 'max:100', 'unique:marcas,nombre']])['nombre'];
        Marca::create(['nombre' => $nombre, 'slug' => Marca::slugPara($nombre), 'activo' => true]);

        return back()->with('ok', 'Marca creada.');
    }

    public function update(Request $request, Marca $marca)
    {
        $nombre = $request->validate(['nombre' => ['required', 'string', 'max:100', Rule::unique('marcas')->ignore($marca->id)]])['nombre'];
        $marca->update(['nombre' => $nombre, 'slug' => Marca::slugPara($nombre, $marca->id), 'activo' => $request->boolean('activo')]);

        return back()->with('ok', 'Marca actualizada.');
    }

    public function destroy(Marca $marca)
    {
        if ($marca->productos()->exists()) {
            return back()->with('error', 'La marca tiene productos; desactívala en lugar de borrarla.');
        }
        $marca->delete();

        return back()->with('ok', 'Marca borrada.');
    }
}
