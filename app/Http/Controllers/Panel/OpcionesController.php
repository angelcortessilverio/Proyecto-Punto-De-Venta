<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Models\Categoria;
use App\Models\Marca;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Alta rápida de categorías y marcas desde el formulario de producto (JSON). */
class OpcionesController extends Controller
{
    public function crearCategoria(Request $request)
    {
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:100'],
            'padre_id' => ['nullable', 'exists:categorias,id'],
        ]);
        $nombre = trim($datos['nombre']);

        $existe = Categoria::whereRaw('LOWER(nombre) = ?', [mb_strtolower($nombre)])
            ->where('padre_id', $datos['padre_id'] ?? null)->first();
        $c = $existe ?? Categoria::create([
            'nombre' => $nombre,
            'padre_id' => $datos['padre_id'] ?? null,
            'slug' => $this->slugCategoria($nombre),
            'activo' => true,
        ]);
        $c->load('padre');

        return response()->json(['id' => $c->id, 'texto' => ($c->padre ? $c->padre->nombre.' › ' : '').$c->nombre, 'nueva' => ! $existe]);
    }

    public function crearMarca(Request $request)
    {
        $nombre = trim($request->validate(['nombre' => ['required', 'string', 'max:100']])['nombre']);
        $existe = Marca::whereRaw('LOWER(nombre) = ?', [mb_strtolower($nombre)])->first();
        $m = $existe ?? Marca::create(['nombre' => $nombre, 'slug' => Marca::slugPara($nombre), 'activo' => true]);

        return response()->json(['id' => $m->id, 'texto' => $m->nombre, 'nueva' => ! $existe]);
    }

    private function slugCategoria(string $nombre): string
    {
        $base = Str::slug($nombre) ?: 'categoria';
        $slug = $base;
        for ($i = 2; Categoria::where('slug', $slug)->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }
}
