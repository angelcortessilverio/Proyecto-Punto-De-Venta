{{-- Gráficas del reporte. Requiere $porDia, $porEmpleado, $porProducto, $porCategoria, $rango --}}
@php
    $g = [
        'dias' => ['etiquetas' => $porDia->map(fn ($d) => \Carbon\Carbon::parse($d->dia)->translatedFormat('D d/m'))->values(),
                   'total' => $porDia->map(fn ($d) => round($d->total, 2))->values(), 'utilidad' => $porDia->map(fn ($d) => round($d->utilidad, 2))->values()],
        'empleados' => ['etiquetas' => $porEmpleado->pluck('nombre')->values(), 'total' => $porEmpleado->map(fn ($e) => round($e->total, 2))->values()],
        'productos' => ['etiquetas' => $porProducto->take(10)->map(fn ($p) => $p->nombre.' ('.$p->um.')')->values(),
                        'total' => $porProducto->take(10)->map(fn ($p) => round($p->total, 2))->values(),
                        'utilidad' => $porProducto->take(10)->map(fn ($p) => round($p->utilidad, 2))->values()],
        'categorias' => ['etiquetas' => $porCategoria->pluck('categoria')->values(), 'total' => $porCategoria->map(fn ($c) => round($c->total, 2))->values()],
    ];
@endphp
<div x-data x-init="graficasReporte(@js($g))" class="mt-6 grid gap-6 lg:grid-cols-2">
    <section class="rounded-xl bg-white p-5 shadow-sm lg:col-span-2">
        <h2 class="font-semibold">Ventas y utilidad por día</h2>
        <div class="mt-3 h-64"><canvas id="g-dias"></canvas></div>
    </section>
    <section class="rounded-xl bg-white p-5 shadow-sm">
        <h2 class="font-semibold">Ventas por empleado</h2>
        <div class="mt-3 h-64"><canvas id="g-empleados"></canvas></div>
    </section>
    <section class="rounded-xl bg-white p-5 shadow-sm">
        <div class="flex items-center justify-between"><h2 class="font-semibold">Ventas por categoría</h2>
            <a href="{{ route('panel.reportes', $rango + ['exportar' => 'categorias']) }}" class="text-sm text-pink-700 hover:underline">⬇ Excel</a></div>
        <div class="mt-3 h-64"><canvas id="g-categorias"></canvas></div>
    </section>
    <section class="rounded-xl bg-white p-5 shadow-sm lg:col-span-2">
        <h2 class="font-semibold">Top 10 productos (venta y utilidad)</h2>
        <div class="mt-3 h-80"><canvas id="g-productos"></canvas></div>
    </section>
</div>

<script>
function graficasReporte(g) {
    const pesos = v => new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN', maximumFractionDigits: 0 }).format(v);
    const rosa = '#db2777', verde = '#16a34a';
    const paleta = ['#db2777', '#f59e0b', '#0ea5e9', '#16a34a', '#8b5cf6', '#ef4444', '#14b8a6', '#f97316', '#64748b', '#84cc16'];
    const valor = c => (typeof c.parsed === 'object' ? (c.chart.options.indexAxis === 'y' ? c.parsed.x : c.parsed.y) : c.parsed);
    const base = {
        responsive: true, maintainAspectRatio: false,
        plugins: { tooltip: { callbacks: { label: c => `${c.dataset.label || c.label}: ${pesos(valor(c))}` } } },
    };
    const vacio = (id, datos) => {
        if (datos.length) return false;
        document.getElementById(id).parentElement.innerHTML = '<p class="pt-20 text-center text-sm text-stone-400">Sin ventas en este periodo</p>';
        return true;
    };

    if (!vacio('g-dias', g.dias.total)) new Chart(document.getElementById('g-dias'), {
        data: { labels: g.dias.etiquetas, datasets: [
            { type: 'bar', label: 'Ventas', data: g.dias.total, backgroundColor: rosa, borderRadius: 4 },
            { type: 'line', label: 'Utilidad', data: g.dias.utilidad, borderColor: verde, backgroundColor: verde, tension: .3, pointRadius: 5 },
        ] },
        options: { ...base, scales: { y: { ticks: { callback: pesos } } } },
    });
    if (!vacio('g-empleados', g.empleados.total)) new Chart(document.getElementById('g-empleados'), {
        type: 'bar',
        data: { labels: g.empleados.etiquetas, datasets: [{ label: 'Ventas', data: g.empleados.total, backgroundColor: paleta, borderRadius: 4 }] },
        options: { ...base, plugins: { ...base.plugins, legend: { display: false } }, scales: { y: { ticks: { callback: pesos } } } },
    });
    if (!vacio('g-categorias', g.categorias.total)) new Chart(document.getElementById('g-categorias'), {
        type: 'doughnut',
        data: { labels: g.categorias.etiquetas, datasets: [{ data: g.categorias.total, backgroundColor: paleta }] },
        options: { ...base, plugins: { ...base.plugins, legend: { position: 'right' } } },
    });
    if (!vacio('g-productos', g.productos.total)) new Chart(document.getElementById('g-productos'), {
        type: 'bar',
        data: { labels: g.productos.etiquetas, datasets: [
            { label: 'Ventas', data: g.productos.total, backgroundColor: rosa, borderRadius: 4 },
            { label: 'Utilidad', data: g.productos.utilidad, backgroundColor: verde, borderRadius: 4 },
        ] },
        options: { ...base, indexAxis: 'y', scales: { x: { ticks: { callback: pesos } } } },
    });
}
</script>
