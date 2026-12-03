<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Models\Articulo;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Reportes de ventas, utilidad e inventario (dueño o administrador). */
class ReporteController extends Controller
{
    public function index(Request $request)
    {
        $desde = $request->filled('desde') ? Carbon::parse($request->query('desde'))->startOfDay() : now()->startOfMonth();
        $hasta = $request->filled('hasta') ? Carbon::parse($request->query('hasta'))->endOfDay() : now()->endOfDay();
        if ($desde->gt($hasta)) {
            [$desde, $hasta] = [$hasta->copy()->startOfDay(), $desde->copy()->endOfDay()];
        }

        $datos = $this->datos($desde, $hasta);

        if ($tipo = $request->query('exportar')) {
            if ($tipo === 'detalle') {
                $datos['detalle'] = $this->detalle($desde, $hasta);
            }

            return $this->csv($tipo, $datos, $desde, $hasta);
        }

        return view('panel.reportes.index', $datos + ['desde' => $desde, 'hasta' => $hasta, 'detalle' => $this->detalle($desde, $hasta, 300)]);
    }

    private function datos(Carbon $desde, Carbon $hasta): array
    {
        $ventas = fn () => DB::table('ventas')->where('ventas.estado', 'completada')->whereBetween('ventas.fecha', [$desde, $hasta]);
        $detalles = fn () => DB::table('venta_detalles')->join('ventas', 'ventas.id', '=', 'venta_detalles.venta_id')
            ->where('ventas.estado', 'completada')->whereBetween('ventas.fecha', [$desde, $hasta]);
        $utilidad = 'SUM(venta_detalles.subtotal - venta_detalles.cantidad * COALESCE(venta_detalles.costo_unitario, 0))';

        $totales = $ventas()->selectRaw('COUNT(*) as ventas, COALESCE(SUM(total), 0) as total')->first();
        $util = (float) $detalles()->selectRaw("COALESCE($utilidad, 0) as u")->value('u');

        $porDia = $detalles()->selectRaw("DATE(ventas.fecha) as dia, COUNT(DISTINCT ventas.id) as ventas, SUM(venta_detalles.subtotal) as total, $utilidad as utilidad")
            ->groupBy('dia')->orderBy('dia')->get();

        $porProducto = $detalles()
            ->join('articulos', 'articulos.id', '=', 'venta_detalles.articulo_id')
            ->join('productos', 'productos.id', '=', 'articulos.producto_id')
            ->join('unidades_medida', 'unidades_medida.id', '=', 'articulos.unidad_medida_id')
            ->groupBy('articulos.id', 'productos.nombre', 'unidades_medida.nombre', 'articulos.codigo_barras')
            ->selectRaw("articulos.id, productos.nombre, unidades_medida.nombre as um, articulos.codigo_barras as codigo,
                SUM(venta_detalles.cantidad) as cantidad, SUM(venta_detalles.subtotal) as total, $utilidad as utilidad")
            ->orderByDesc('total')->get();

        $sinVentas = Articulo::with(['producto', 'unidadMedida'])->where('activo', true)
            ->whereNotIn('id', $porProducto->pluck('id'))->where('stock', '>', 0)
            ->orderByDesc('stock')->limit(15)->get();

        $porEmpleado = $ventas()->join('usuarios', 'usuarios.id', '=', 'ventas.usuario_id')
            ->groupBy('usuarios.nombre')->selectRaw('usuarios.nombre, COUNT(*) as ventas, SUM(ventas.total) as total')
            ->orderByDesc('total')->get();

        $porMetodo = $ventas()->groupBy('metodo_pago')->selectRaw('metodo_pago, COUNT(*) as ventas, SUM(total) as total')->get();

        $porCanal = $ventas()->selectRaw("CASE WHEN pedido_id IS NULL THEN 'Mostrador' ELSE 'Pedidos en línea' END as canal, COUNT(*) as ventas, SUM(total) as total")
            ->groupBy('canal')->get();

        // Por categoría (las subcategorías se suman a su categoría principal).
        $porCategoria = $detalles()
            ->join('articulos', 'articulos.id', '=', 'venta_detalles.articulo_id')
            ->join('productos', 'productos.id', '=', 'articulos.producto_id')
            ->leftJoin('categorias as c', 'c.id', '=', 'productos.categoria_id')
            ->leftJoin('categorias as cp', 'cp.id', '=', 'c.padre_id')
            ->selectRaw("COALESCE(cp.nombre, c.nombre, 'Sin categoría') as categoria, SUM(venta_detalles.subtotal) as total, $utilidad as utilidad")
            ->groupBy('categoria')->orderByDesc('total')->get();

        $inventario = DB::table('articulos')->where('activo', true)->selectRaw(
            'SUM(stock * costo) as a_costo, SUM(stock * precio) as a_precio, SUM(CASE WHEN stock <= stock_minimo THEN 1 ELSE 0 END) as bajo_minimo, COUNT(*) as articulos'
        )->first();

        return [
            'totales' => $totales,
            'utilidad' => $util,
            'porDia' => $porDia,
            'porProducto' => $porProducto,
            'sinVentas' => $sinVentas,
            'porEmpleado' => $porEmpleado,
            'porMetodo' => $porMetodo,
            'porCanal' => $porCanal,
            'porCategoria' => $porCategoria,
            'especiales' => DB::table('pagos_especiales')->whereBetween('fecha', [$desde, $hasta])
                ->selectRaw('COUNT(*) as pagos, COALESCE(SUM(monto), 0) as total')->first(),
            'inventario' => $inventario,
        ];
    }

    /**
     * Desglose renglón por renglón: cada artículo de cada venta con folios,
     * quién cobró/entregó, quién surtió, cantidad, UM, precio, costo y margen.
     */
    private function detalle(Carbon $desde, Carbon $hasta, ?int $limite = null)
    {
        return DB::table('venta_detalles')
            ->join('ventas', 'ventas.id', '=', 'venta_detalles.venta_id')
            ->join('usuarios as cobro', 'cobro.id', '=', 'ventas.usuario_id')
            ->leftJoin('pedidos', 'pedidos.id', '=', 'ventas.pedido_id')
            ->leftJoin('usuarios as surtio', 'surtio.id', '=', 'pedidos.surtido_por')
            ->leftJoin('clientes', 'clientes.id', '=', 'pedidos.cliente_id')
            ->join('articulos', 'articulos.id', '=', 'venta_detalles.articulo_id')
            ->join('productos', 'productos.id', '=', 'articulos.producto_id')
            ->join('unidades_medida as um', 'um.id', '=', 'articulos.unidad_medida_id')
            ->leftJoin('categorias as c', 'c.id', '=', 'productos.categoria_id')
            ->where('ventas.estado', 'completada')->whereBetween('ventas.fecha', [$desde, $hasta])
            ->selectRaw('ventas.fecha, ventas.folio as folio_venta, pedidos.folio as folio_pedido, ventas.metodo_pago,
                cobro.nombre as entrego, surtio.nombre as surtio, clientes.nombre as cliente,
                productos.nombre as producto, c.nombre as categoria, um.nombre as um, articulos.codigo_barras as codigo,
                venta_detalles.cantidad, venta_detalles.precio_unitario, COALESCE(venta_detalles.costo_unitario, 0) as costo_unitario,
                venta_detalles.subtotal')
            ->orderByDesc('ventas.fecha')->orderBy('venta_detalles.id')
            ->when($limite, fn ($q) => $q->limit($limite))
            ->get()
            ->map(function ($r) {
                $r->costo_total = round((float) $r->cantidad * (float) $r->costo_unitario, 2);
                $r->utilidad = round((float) $r->subtotal - $r->costo_total, 2);
                $r->margen = (float) $r->subtotal > 0 ? round($r->utilidad / (float) $r->subtotal * 100, 1) : 0;

                return $r;
            });
    }

    /** CSV que Excel abre directo (UTF-8 con BOM, separado por comas). */
    private function csv(string $tipo, array $d, Carbon $desde, Carbon $hasta): StreamedResponse
    {
        [$encabezados, $filas] = match ($tipo) {
            'detalle' => [['Fecha', 'Hora', 'Folio venta', 'Folio pedido', 'Canal', 'Entregó / cobró', 'Surtió', 'Cliente', 'Producto', 'Categoría', 'Código', 'UM',
                'Cantidad', 'Precio unitario', 'Costo unitario', 'Importe', 'Costo total', 'Utilidad', 'Margen %', 'Forma de pago'],
                $d['detalle']->map(fn ($r) => [substr($r->fecha, 0, 10), substr($r->fecha, 11, 5), $r->folio_venta, $r->folio_pedido ?? '',
                    $r->folio_pedido ? 'Pedido en línea' : 'Mostrador', $r->entrego, $r->surtio ?? '', $r->cliente ?? '', $r->producto, $r->categoria ?? '',
                    $r->codigo, $r->um, +$r->cantidad, round($r->precio_unitario, 2), round($r->costo_unitario, 2), round($r->subtotal, 2),
                    $r->costo_total, $r->utilidad, $r->margen, $r->metodo_pago])],
            'categorias' => [['Categoría', 'Total vendido', 'Utilidad', 'Margen %'],
                $d['porCategoria']->map(fn ($r) => [$r->categoria, round($r->total, 2), round($r->utilidad, 2), $r->total > 0 ? round($r->utilidad / $r->total * 100, 1) : 0])],
            'dias' => [['Día', 'Ventas', 'Total', 'Utilidad'],
                $d['porDia']->map(fn ($r) => [$r->dia, $r->ventas, round($r->total, 2), round($r->utilidad, 2)])],
            'empleados' => [['Empleado', 'Ventas', 'Total'],
                $d['porEmpleado']->map(fn ($r) => [$r->nombre, $r->ventas, round($r->total, 2)])],
            default => [['Producto', 'Unidad', 'Código', 'Cantidad', 'Total vendido', 'Utilidad', 'Margen %'],
                $d['porProducto']->map(fn ($r) => [$r->nombre, $r->um, $r->codigo, +$r->cantidad, round($r->total, 2), round($r->utilidad, 2),
                    $r->total > 0 ? round($r->utilidad / $r->total * 100, 1) : 0])],
        };
        $nombre = "reporte-{$tipo}-{$desde->format('Ymd')}-{$hasta->format('Ymd')}.csv";

        return response()->streamDownload(function () use ($encabezados, $filas) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $encabezados);
            foreach ($filas as $f) {
                fputcsv($out, $f);
            }
            fclose($out);
        }, $nombre, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
