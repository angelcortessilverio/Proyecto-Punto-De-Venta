<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="base-url" content="{{ url('/') }}">
    <title>@yield('titulo', 'Panel') · {{ \App\Models\ConfiguracionSitio::nombre() }}</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    <link rel="icon" type="image/svg+xml" href="{{ asset('icono.svg') }}">
    <link rel="apple-touch-icon" href="{{ asset('icono-256.png') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-stone-100 text-stone-800">
@php
    $u = auth()->user();
    $menu = [
        ['panel.inicio', 'Inicio', 1, 'panel.inicio'],
        ['panel.venta', 'Vender (mostrador)', 1, 'panel.venta'],
        ['panel.pedidos.index', 'Pedidos en línea', 1, 'panel.pedidos.*'],
        ['panel.especiales.index', 'Pedidos especiales', 1, 'panel.especiales.*'],
        ['panel.ventas.index', 'Ventas del día', 1, 'panel.ventas.*'],
        ['panel.caja', 'Caja y corte', 1, 'panel.caja*'],
        ['panel.entrada', 'Entrada de mercancía', 1, 'panel.entrada*'],
        ['panel.inventario.ajustes', 'Ajustes y empaques', 1, 'panel.inventario.*'],
        ['panel.etiquetas', 'Etiquetas', 1, 'panel.etiquetas*'],
        ['panel.movimientos', 'Movimientos', 2, 'panel.movimientos'],
        ['panel.reportes', 'Reportes', 3, 'panel.reportes*'],
        ['panel.productos.index', 'Productos', 3, 'panel.productos.*'],
        ['panel.categorias.index', 'Categorías', 3, 'panel.categorias.*'],
        ['panel.promociones', 'Promociones', 3, 'panel.promociones*'],
        ['panel.temporadas', 'Temporadas', 3, 'panel.temporadas*'],
        ['panel.usuarios.index', 'Usuarios', 3, 'panel.usuarios.*'],
        ['panel.descargas', 'App de escritorio', 3, 'panel.descargas*'],
        ['panel.unidades.index', 'Unidades de medida', 4, 'panel.unidades.*'],
        ['panel.admin.inventario', 'Ajustes de inventario', 4, 'panel.admin.inventario*'],
        ['panel.sitio', 'Personalizar tienda', 4, 'panel.sitio*'],
        ['panel.bitacora', 'Bitácora', 4, 'panel.bitacora'],
    ];
@endphp
<div class="flex min-h-screen" x-data="{ abierto: false }">
    {{-- Menú lateral --}}
    {{-- En celular el menú se abre con ☰ y se cierra tocando fuera --}}
    <div x-show="abierto" x-cloak @click="abierto = false" class="fixed inset-0 z-20 bg-black/40 md:hidden"></div>
    <aside class="fixed inset-y-0 left-0 z-30 w-60 overflow-y-auto bg-pink-700 text-pink-50 transition-all duration-200 md:static md:!translate-x-0"
           :class="abierto ? 'translate-x-0' : '-translate-x-full'">
        <div class="flex items-center gap-2.5 px-5 py-4 text-xl font-semibold"><img src="{{ asset('icono-256.png') }}" alt="" class="h-9 w-9 shrink-0 rounded-lg"><span class="leading-tight">{{ \App\Models\ConfiguracionSitio::nombre() }}</span></div>
        @php
            // Avisos iniciales; luego se actualizan solos cada 10 s (sin recargar la página).
            $iniciales = [
                'mensajes' => \App\Models\Mensaje::whereNull('usuario_id')->whereNull('leido_en')->distinct()->count('conversacion_id'),
                'pedidos' => \App\Models\Pedido::whereIn('estado', ['pendiente', 'surtiendo', 'listo'])->selectRaw('estado, count(*) n')->groupBy('estado')->pluck('n', 'estado'),
                'especiales' => \App\Models\PedidoEspecial::whereIn('estado', ['solicitado', 'cotizado', 'aceptado', 'en_preparacion', 'listo'])->selectRaw('estado, count(*) n')->groupBy('estado')->pluck('n', 'estado'),
            ];
            $avisos = [
                'panel.pedidos.index' => ['pedidos', [
                    ['pendiente', 'Por surtir', 'bg-amber-300 text-stone-900', 'activos'],
                    ['surtiendo', 'Surtiendo', 'bg-sky-300 text-stone-900', 'activos'],
                    ['listo', 'Listos', 'bg-green-300 text-stone-900', 'activos'],
                ]],
                'panel.especiales.index' => ['especiales', [
                    ['solicitado', 'Por cotizar', 'bg-amber-300 text-stone-900', 'nuevos'],
                    ['cotizado', 'Cotizados', 'bg-sky-300 text-stone-900', 'cotizados'],
                    ['aceptado', 'Sin anticipo', 'bg-violet-300 text-stone-900', 'cotizados'],
                    ['en_preparacion', 'Preparando', 'bg-blue-300 text-stone-900', 'preparacion'],
                    ['listo', 'Listos', 'bg-green-300 text-stone-900', 'listos'],
                ]],
            ];
        @endphp
        <nav class="space-y-1 px-3" x-data="avisosPanel(@js(['mensajes' => $iniciales['mensajes'], 'pedidos' => (object) $iniciales['pedidos']->all(), 'especiales' => (object) $iniciales['especiales']->all()]))">
            <a href="{{ route('panel.chat') }}"
               class="flex items-center justify-between rounded-lg px-3 py-2 {{ request()->routeIs('panel.chat*') ? 'bg-pink-900 font-medium' : 'hover:bg-pink-600' }}"
               :class="a.mensajes > 0 && @js(! request()->routeIs('panel.chat*')) ? 'bg-sky-500 font-medium text-white hover:bg-sky-400' : ''">
                💬 Mensajes <span x-show="a.mensajes > 0" x-cloak class="rounded-full bg-white px-2 text-xs font-bold text-sky-700" x-text="a.mensajes"></span>
            </a>
            @foreach ($menu as [$ruta, $texto, $nivel, $patron])
                @if ($u->tieneNivel($nivel))
                    <div class="flex items-center gap-1 rounded-lg pr-2 {{ request()->routeIs($patron) ? 'bg-pink-900 font-medium' : 'hover:bg-pink-600' }}">
                        <a href="{{ route($ruta) }}" class="flex-1 px-3 py-2">{{ $texto }}</a>
                        {{-- Un círculo por estado pendiente: el número y el color del estado (el nombre sale al pasar el mouse) --}}
                        @if (isset($avisos[$ruta]))
                            @php [$clave, $estados] = $avisos[$ruta]; @endphp
                            @foreach ($estados as [$estado, $etq, $color, $pestana])
                                <a href="{{ route($ruta, ['ver' => $pestana]) }}" x-show="(a.{{ $clave }}['{{ $estado }}'] || 0) > 0" x-cloak
                                   :title="'{{ $etq }}: ' + (a.{{ $clave }}['{{ $estado }}'] || 0)"
                                   class="flex h-5 min-w-5 items-center justify-center rounded-full px-1 text-[11px] font-bold shadow-sm {{ $color }} hover:scale-110"
                                   x-text="a.{{ $clave }}['{{ $estado }}']">{{ $iniciales[$clave][$estado] ?? '' }}</a>
                            @endforeach
                        @endif
                    </div>
                @endif
            @endforeach
            @if ($u->tieneNivel(\App\Models\Rol::ENCARGADO) && ($solicitudesCorte = \App\Models\SolicitudCorte::where('estado', 'pendiente')->count()))
                <a href="{{ route('panel.caja.solicitudes') }}"
                   class="mt-2 flex items-center justify-between rounded-lg bg-amber-400 px-3 py-2 font-medium text-stone-900 hover:bg-amber-300">
                    ⏳ Corte por autorizar <span class="rounded-full bg-stone-900 px-2 text-xs text-white">{{ $solicitudesCorte }}</span>
                </a>
            @endif
        </nav>
        @if ($sync = \App\Http\Controllers\Panel\SincronizacionController::estado())
            <div class="m-3 rounded-lg border px-3 py-2 text-xs {{ $sync['ok'] ? 'border-pink-500 bg-pink-800/40' : 'border-amber-300 bg-amber-100 text-amber-900' }}">
                <div class="font-medium">{{ $sync['ok'] ? '✓ Sincronizado con la web' : '⚠ Sin sincronizar' }}</div>
                <div class="mt-0.5 opacity-90">{{ $sync['mensaje'] }}</div>
                @if ($sync['actualizacion'])<div class="mt-1 rounded bg-white/15 px-2 py-1 font-medium">⬆ Hay una versión nueva ({{ $sync['actualizacion'] }}). Cierra El Ofertón y ábrelo otra vez para instalarla.</div>@endif
                @if ($sync['pendiente'])<div class="mt-0.5 font-medium">● Hay cambios por enviar{{ $sync['ok'] ? '' : ': se mandan solos al volver la conexión' }}</div>@endif
                @if ($sync['hora'])<div class="mt-0.5 opacity-75">Última vez: {{ $sync['hora']->diffForHumans() }}</div>@endif
                @if ($u->tieneNivel(\App\Models\Rol::DUENO))
                    <form method="POST" action="{{ route('panel.sincronizar') }}" class="mt-2">@csrf
                        <button class="w-full rounded border border-current px-2 py-1 font-medium hover:bg-white/10">Sincronizar ahora</button>
                    </form>
                @endif
            </div>
        @endif
    </aside>

    <div class="flex min-w-0 flex-1 flex-col">
        <header class="flex items-center justify-between gap-4 border-b border-stone-200 bg-white px-4 py-3">
            <button class="rounded p-2 md:hidden" @click="abierto = !abierto" aria-label="Menú">☰</button>
            <h1 class="text-lg font-semibold">@yield('titulo', 'Panel')</h1>
            <div class="flex items-center gap-3 text-sm">
                <span class="hidden sm:inline">{{ $u->nombre }} · <span class="text-stone-500">{{ $u->rol->nombre }}</span></span>
                <form method="POST" action="{{ route('panel.logout') }}">
                    @csrf
                    <button class="rounded-lg border border-stone-300 px-3 py-1.5 hover:bg-stone-100">Salir</button>
                </form>
            </div>
        </header>

        <main class="mx-auto w-full max-w-6xl flex-1 p-4 md:p-6">
            @if (session('ok'))
                <div class="mb-4 rounded-lg border border-green-300 bg-green-50 px-4 py-3 text-green-800">{{ session('ok') }}</div>
            @endif
            @if (session('error'))
                <div class="mb-4 rounded-lg border border-red-300 bg-red-50 px-4 py-3 text-red-800">{{ session('error') }}</div>
            @endif
            @if ($errors->any())
                <div class="mb-4 rounded-lg border border-red-300 bg-red-50 px-4 py-3 text-red-800">
                    <ul class="list-inside list-disc">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
                </div>
            @endif

            @yield('contenido')
        </main>
    </div>
</div>
<script>
// Avisos del menú: mensajes y pedidos pendientes. Se consultan cada 10 s (no cuenta como actividad del panel).
function avisosPanel(inicial) {
    const total = o => Object.values(o || {}).reduce((s, n) => s + Number(n), 0);
    const tituloBase = document.title.replace(/^(💬|🔔) /, '');
    return {
        a: inicial,
        init() {
            // Sockets: al llegar un aviso se actualiza al instante y se avisa a la pantalla abierta.
            window.escuchar?.('panel', (e) => { this.revisar(); window.dispatchEvent(new CustomEvent('panel-aviso', { detail: e })); });
            // Cualquier pantalla puede pedir que se revisen los avisos ya (por ejemplo, al leer mensajes).
            window.addEventListener('avisos-revisar', () => this.revisar());
            // Respaldo: cada 10 s sin sockets; cada 60 s con sockets conectados.
            let n = 0;
            setInterval(() => { n++; if (!window.tiempoReal?.conectado || n % 6 === 0) this.revisar(); }, 10000);
        },
        async revisar() {
            try {
                const r = await fetch(@js(route('panel.chat.contador')), { headers: { Accept: 'application/json', 'X-Sondeo': '1' } });
                if (!r.ok) return;
                const d = await r.json();
                const nuevo = { mensajes: d.pendientes, pedidos: d.pedidos || {}, especiales: d.especiales || {} };
                const llegoPedido = (nuevo.pedidos.pendiente || 0) > (this.a.pedidos.pendiente || 0)
                    || (nuevo.especiales.solicitado || 0) > (this.a.especiales.solicitado || 0);
                const llegoMensaje = nuevo.mensajes > this.a.mensajes;
                if (llegoPedido || llegoMensaje) {
                    document.title = (llegoPedido ? '🔔 ' : '💬 ') + tituloBase;
                    this.sonar();
                }
                // Si algo cambió (aunque sea por la consulta periódica), avisa a la pantalla abierta para que se refresque.
                const firma = o => JSON.stringify(o);
                if (firma(nuevo.pedidos) !== firma(this.a.pedidos)) window.dispatchEvent(new CustomEvent('panel-aviso', { detail: { tipo: 'pedidos' } }));
                if (firma(nuevo.especiales) !== firma(this.a.especiales)) window.dispatchEvent(new CustomEvent('panel-aviso', { detail: { tipo: 'especiales' } }));
                if (nuevo.mensajes !== this.a.mensajes) window.dispatchEvent(new CustomEvent('panel-aviso', { detail: { tipo: 'chat' } }));
                this.a = nuevo;
            } catch (e) {}
        },
        sonar() {
            try {
                const ctx = new (window.AudioContext || window.webkitAudioContext)();
                [0, 0.18].forEach(t => {
                    const o = ctx.createOscillator(), g = ctx.createGain();
                    o.frequency.value = 988; g.gain.setValueAtTime(0.07, ctx.currentTime + t);
                    g.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + t + 0.15);
                    o.connect(g).connect(ctx.destination); o.start(ctx.currentTime + t); o.stop(ctx.currentTime + t + 0.15);
                });
            } catch (e) {}
        },
    };
}
</script>
</body>
</html>
