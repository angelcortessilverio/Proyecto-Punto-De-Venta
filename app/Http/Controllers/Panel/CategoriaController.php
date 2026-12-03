<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Models\Categoria;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class CategoriaController extends Controller
{
    public function index()
    {
        $categorias = Categoria::with('padre')->withCount('productos')
            ->orderByRaw('COALESCE(padre_id, id), padre_id IS NOT NULL, nombre')
            ->get();

        return view('panel.categorias.index', [
            'categorias' => $categorias,
            'principales' => Categoria::whereNull('padre_id')->orderBy('nombre')->get(),
            'marcas' => \App\Models\Marca::withCount('productos')->orderBy('nombre')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $datos = $this->validar($request);
        Categoria::create($datos + ['slug' => $this->slug($datos['nombre'])]);

        return back()->with('ok', 'Categoría creada.');
    }

    public function edit(Categoria $categoria)
    {
        return view('panel.categorias.edit', [
            'categoria' => $categoria,
            'principales' => Categoria::whereNull('padre_id')->whereKeyNot($categoria->id)->orderBy('nombre')->get(),
        ]);
    }

    public function update(Request $request, Categoria $categoria)
    {
        $datos = $this->validar($request, $categoria);
        if ($datos['nombre'] !== $categoria->nombre) {
            $datos['slug'] = $this->slug($datos['nombre'], $categoria->id);
        }
        $categoria->update($datos);

        return redirect()->route('panel.categorias.index')->with('ok', 'Categoría actualizada.');
    }

    public function destroy(Categoria $categoria)
    {
        if ($categoria->productos()->exists() || $categoria->subcategorias()->exists()) {
            return back()->with('error', 'No se puede borrar: tiene productos o subcategorías. Mejor desactívala.');
        }
        $categoria->delete();

        return back()->with('ok', 'Categoría borrada.');
    }

    private function validar(Request $request, ?Categoria $categoria = null): array
    {
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:100'],
            'padre_id' => ['nullable', Rule::exists('categorias', 'id')->whereNull('padre_id')],
        ]);
        $datos['activo'] = $request->boolean('activo', true);

        if ($categoria && (int) ($datos['padre_id'] ?? 0) === $categoria->id) {
            $datos['padre_id'] = null;
        }

        return $datos;
    }

    private function slug(string $nombre, ?int $ignorar = null): string
    {
        $base = Str::slug($nombre) ?: 'categoria';
        $slug = $base;
        $i = 2;
        while (Categoria::where('slug', $slug)->when($ignorar, fn ($q) => $q->whereKeyNot($ignorar))->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }
}
