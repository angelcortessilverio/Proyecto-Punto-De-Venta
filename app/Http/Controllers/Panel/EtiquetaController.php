<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Models\Articulo;
use App\Support\CodigoBarras;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Imprimir etiquetas con código de barras. */
class EtiquetaController extends Controller
{
    const FORMATOS = [
        'carta' => 'Hoja carta, 3 × 10 etiquetas (63 × 25 mm)',
        'termica' => 'Impresora de etiquetas, 50 × 25 mm (una por etiqueta)',
    ];

    public function index(Request $request)
    {
        // Permite llegar con artículos preseleccionados: ?articulos[]=1&articulos[]=2
        $pre = Articulo::with(['producto', 'unidadMedida'])->whereIn('id', (array) $request->query('articulos', []))->get()
            ->map(fn ($a) => $this->json($a) + ['copias' => 1]);

        return view('panel.etiquetas.index', ['formatos' => self::FORMATOS, 'preseleccion' => $pre]);
    }

    public function buscar(Request $request)
    {
        $q = trim((string) $request->query('q'));
        $base = Articulo::with(['producto', 'unidadMedida'])->where('activo', true);
        $exacto = (clone $base)->where('codigo_barras', $q)->first();
        $lista = $exacto ? collect([$exacto])
            : $base->whereHas('producto', fn ($p) => $p->where('nombre', 'like', "%{$q}%"))->limit(15)->get();

        return response()->json(['exacto' => (bool) $exacto, 'resultados' => $lista->map(fn ($a) => $this->json($a))->values()]);
    }

    public function imprimir(Request $request)
    {
        $datos = $request->validate([
            'copias' => ['required', 'array', 'min:1'],
            'copias.*' => ['integer', 'min:0', 'max:500'],
            'formato' => ['required', Rule::in(array_keys(self::FORMATOS))],
            'precio' => ['nullable', 'boolean'],
        ]);

        $articulos = Articulo::with(['producto', 'unidadMedida'])->whereIn('id', array_keys($datos['copias']))->get()->keyBy('id');
        $etiquetas = collect();
        foreach ($datos['copias'] as $id => $n) {
            if ($a = $articulos[$id] ?? null) {
                $svg = CodigoBarras::svg($a->codigo_barras);
                for ($i = 0; $i < $n; $i++) {
                    $etiquetas->push(['a' => $a, 'svg' => $svg]);
                }
            }
        }
        abort_if($etiquetas->isEmpty(), 422, 'No hay etiquetas para imprimir.');

        return view('panel.etiquetas.imprimir', [
            'etiquetas' => $etiquetas,
            'formato' => $datos['formato'],
            'conPrecio' => $request->boolean('precio'),
        ]);
    }

    /** Genera un código interno único (para productos sin código de fábrica). */
    public function codigoInterno()
    {
        return response()->json(['codigo' => CodigoBarras::generarInterno()]);
    }

    private function json(Articulo $a): array
    {
        return ['id' => $a->id, 'nombre' => $a->producto->nombre, 'um' => $a->unidadMedida->nombre,
            'codigo' => $a->codigo_barras, 'precio' => (float) $a->precio];
    }
}
