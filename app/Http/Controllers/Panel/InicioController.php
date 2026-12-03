<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Models\Articulo;
use App\Models\Producto;

class InicioController extends Controller
{
    public function __invoke()
    {
        $bajoStock = Articulo::with(['producto', 'unidadMedida'])
            ->where('activo', true)
            ->whereColumn('stock', '<=', 'stock_minimo')
            ->orderBy('stock')
            ->limit(15)
            ->get();

        return view('panel.inicio', [
            'totalProductos' => Producto::where('activo', true)->count(),
            'totalArticulos' => Articulo::where('activo', true)->count(),
            'bajoStock' => $bajoStock,
        ]);
    }
}
