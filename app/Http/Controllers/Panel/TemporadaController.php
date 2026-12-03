<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Models\ModeloEspecial;
use App\Models\Temporada;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Temporadas y catálogo de modelos para pedidos especiales (dueño o administrador). */
class TemporadaController extends Controller
{
    public function index()
    {
        return view('panel.temporadas.index', [
            'temporadas' => Temporada::withCount(['productos', 'modelos'])->orderBy('inicia')->get()
                ->sortBy(fn ($t) => $t->inicia->format('md'))->values(),
            'modelos' => ModeloEspecial::with('temporada')->orderByDesc('activo')->orderBy('nombre')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $datos = $this->validar($request);
        $datos['slug'] = $this->slug($datos['nombre']);
        Temporada::create($datos);

        return back()->with('ok', 'Temporada creada.');
    }

    public function update(Request $request, Temporada $temporada)
    {
        // Cambio rápido de modo (botones Automático / Mostrar / Ocultar).
        if ($request->has('solo_modo')) {
            $temporada->update(['modo' => $request->validate(['modo' => ['required', Rule::in(['auto', 'mostrar', 'ocultar'])]])['modo']]);

            return back()->with('ok', "“{$temporada->nombre}”: ".['auto' => 'se muestra según sus fechas', 'mostrar' => 'visible en la tienda', 'ocultar' => 'oculta en la tienda'][$temporada->modo].'.');
        }

        $temporada->update($this->validar($request));

        return back()->with('ok', 'Temporada actualizada.');
    }

    public function destroy(Temporada $temporada)
    {
        if ($temporada->productos()->exists() || $temporada->modelos()->exists()) {
            return back()->with('error', 'Tiene productos o modelos ligados. Quítaselos primero o mejor ocúltala.');
        }
        $temporada->delete();

        return back()->with('ok', 'Temporada borrada.');
    }

    public function modeloStore(Request $request)
    {
        $datos = $this->validarModelo($request);
        ModeloEspecial::create($datos + ['activo' => true]);

        return back()->with('ok', 'Modelo agregado al catálogo de pedidos especiales.');
    }

    public function modeloUpdate(Request $request, ModeloEspecial $modelo)
    {
        $modelo->update($this->validarModelo($request, $modelo) + ['activo' => $request->boolean('activo')]);

        return back()->with('ok', 'Modelo actualizado.');
    }

    private function validar(Request $request): array
    {
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:80'],
            'emoji' => ['nullable', 'string', 'max:8'],
            'inicia' => ['required', 'date'],
            'termina' => ['required', 'date'],
            'modo' => ['required', Rule::in(['auto', 'mostrar', 'ocultar'])],
            'descripcion' => ['nullable', 'string', 'max:500'],
        ]);
        $datos['repetir_anual'] = $request->boolean('repetir_anual');

        return $datos;
    }

    private function validarModelo(Request $request, ?ModeloEspecial $modelo = null): array
    {
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:120'],
            'temporada_id' => ['nullable', 'exists:temporadas,id'],
            'descripcion' => ['nullable', 'string', 'max:1000'],
            'precio_base' => ['nullable', 'numeric', 'min:0'],
            'imagen' => ['nullable', 'image', 'max:4096'],
        ]);
        unset($datos['imagen']);
        if ($request->hasFile('imagen')) {
            if ($modelo?->imagen) {
                Storage::disk('publico')->delete($modelo->imagen);
            }
            $datos['imagen'] = $request->file('imagen')->store('especiales', 'publico');
        }

        return $datos;
    }

    private function slug(string $nombre): string
    {
        $base = Str::slug($nombre) ?: 'temporada';
        $slug = $base;
        for ($i = 2; Temporada::where('slug', $slug)->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }
}
