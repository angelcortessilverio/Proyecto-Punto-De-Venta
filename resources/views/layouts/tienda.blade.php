<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="base-url" content="{{ url('/') }}">
    @php $nombre = $sitio['nombre_tienda'] ?? config('app.name'); @endphp
    <title>@yield('titulo', 'Tienda') · {{ $nombre }}</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    <link rel="icon" type="image/svg+xml" href="{{ asset('icono.svg') }}">
    <link rel="apple-touch-icon" href="{{ asset('icono-256.png') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        :root { --primario: {{ $sitio['color_primario'] ?? '#E91E63' }}; --secundario: {{ $sitio['color_secundario'] ?? '#FFC107' }}; }
    </style>
</head>
<body class="flex min-h-screen flex-col bg-stone-50 text-stone-800">
    <header class="sticky top-0 z-30 bg-[var(--primario)] text-white shadow">
        <div class="mx-auto flex max-w-6xl items-center gap-4 px-4 py-3">
            <a href="{{ route('tienda.inicio') }}" class="flex items-center gap-2 text-xl font-bold">
                @if (! empty($sitio['logo']))
                    <img src="{{ asset('uploads/'.$sitio['logo']) }}" alt="" class="h-9 w-auto">
                @else
                    <span>🍬</span>
                @endif
                <span>{{ $nombre }}</span>
            </a>
            <form action="{{ route('tienda.inicio') }}" class="hidden flex-1 md:block">
                <input name="q" value="{{ request('q') }}" placeholder="Buscar dulces…" class="!mt-0 !border-0 text-stone-800">
            </form>
            <nav class="ml-auto flex items-center gap-4 text-sm">
                @auth('cliente')
                    <a href="{{ route('tienda.pedidos') }}" class="hover:underline">Mis pedidos</a>
                    <form method="POST" action="{{ route('tienda.logout') }}">@csrf<button class="hover:underline">Salir</button></form>
                @else
                    <a href="{{ route('tienda.login') }}" class="hover:underline">Entrar</a>
                    <a href="{{ route('tienda.registro') }}" class="hidden hover:underline sm:inline">Crear cuenta</a>
                @endauth
                <a href="{{ route('tienda.carrito') }}" class="relative rounded-full bg-white/20 px-3 py-1.5 font-medium hover:bg-white/30">
                    🛒 Carrito
                    @if ($piezasCarrito > 0)
                        <span data-carrito-piezas class="absolute -right-2 -top-2 rounded-full bg-[var(--secundario)] px-1.5 text-xs font-bold text-stone-900">{{ +$piezasCarrito }}</span>
                    @endif
                </a>
            </nav>
        </div>
        @if ($categoriasMenu->isNotEmpty())
        <div class="bg-black/10">
            <div class="mx-auto flex max-w-6xl gap-1 overflow-x-auto px-4 text-sm">
                <a href="{{ route('tienda.inicio') }}" class="whitespace-nowrap px-3 py-2 hover:bg-white/10">Todo</a>
                <a href="{{ route('tienda.inicio', ['ofertas' => 1]) }}" class="whitespace-nowrap px-3 py-2 font-semibold hover:bg-white/10">🔥 Ofertas</a>
                @foreach ($temporadasMenu as $t)
                    <a href="{{ route('tienda.inicio', ['temporada' => $t->slug]) }}" class="whitespace-nowrap px-3 py-2 font-semibold hover:bg-white/10">{{ $t->titulo }}</a>
                @endforeach
                <a href="{{ route('tienda.especiales.nuevo') }}" class="whitespace-nowrap px-3 py-2 font-semibold hover:bg-white/10">🎁 Pedido especial</a>
                @foreach ($categoriasMenu as $c)
                    <div class="group relative" x-data="{ o: false }" @mouseleave="o = false">
                        <a href="{{ route('tienda.inicio', ['categoria' => $c->slug]) }}" @mouseenter="o = true" class="block whitespace-nowrap px-3 py-2 hover:bg-white/10">{{ $c->nombre }}</a>
                        @if ($c->subcategorias->isNotEmpty())
                            <div x-show="o" x-cloak class="absolute left-0 z-40 min-w-48 rounded-b-lg bg-white py-1 text-stone-800 shadow-lg">
                                @foreach ($c->subcategorias as $s)
                                    <a href="{{ route('tienda.inicio', ['categoria' => $s->slug]) }}" class="block px-4 py-2 hover:bg-stone-100">{{ $s->nombre }}</a>
                                @endforeach
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>
        </div>
        @endif
    </header>

    <main class="mx-auto w-full max-w-6xl flex-1 p-4">
        @if (session('ok'))
            <div class="mb-4 rounded-lg border border-green-300 bg-green-50 px-4 py-3 text-green-800">{{ session('ok') }}</div>
        @endif
        @if (session('error'))
            <div class="mb-4 rounded-lg border border-red-300 bg-red-50 px-4 py-3 text-red-800">{{ session('error') }}</div>
        @endif
        @yield('contenido')
    </main>

    <footer class="border-t border-stone-200 bg-white py-6 text-center text-sm text-stone-500">
        <div class="font-medium text-stone-700">{{ $nombre }}</div>
        @if (! empty($sitio['direccion']))<div>{{ $sitio['direccion'] }}</div>@endif
        @if (! empty($sitio['telefono']))<div>Tel. {{ $sitio['telefono'] }}</div>@endif
        @if (! empty($sitio['horario']))<div>{{ $sitio['horario'] }}</div>@endif
        <div class="mt-2">Haz tu pedido en línea y recógelo en tienda. Pagas al recoger.</div>
    </footer>

    {{-- Visor de imagen ampliada --}}
    <div x-data="{ src: null, titulo: '' }" @ver-imagen.window="src = $event.detail.src; titulo = $event.detail.titulo"
         @keydown.escape.window="src = null" x-show="src" x-cloak x-transition.opacity
         class="fixed inset-0 z-[60] flex items-center justify-center bg-black/80 p-4" @click.self="src = null">
        <div class="relative max-h-full max-w-3xl">
            <button type="button" @click="src = null" class="absolute -right-3 -top-3 z-10 h-9 w-9 rounded-full bg-white text-2xl leading-none shadow" aria-label="Cerrar">×</button>
            <img :src="src" :alt="titulo" class="max-h-[85vh] w-auto rounded-xl bg-white object-contain">
            <div class="mt-2 text-center font-medium text-white" x-text="titulo"></div>
        </div>
    </div>

    {{-- Chat con la tienda --}}
    <div x-data="chatTienda()" x-init="iniciar()" @abrir-chat.window="abierto = true; texto = $event.detail; cargar()" class="fixed bottom-4 right-4 z-40">
        <div x-show="abierto" x-cloak x-transition
             class="mb-3 flex h-[28rem] max-h-[75vh] w-[22rem] max-w-[calc(100vw-2rem)] flex-col overflow-hidden rounded-2xl bg-white shadow-2xl">
            <div class="flex items-center justify-between bg-[var(--primario)] px-4 py-3 text-white">
                <div>
                    <div class="font-semibold">Chatea con la tienda</div>
                    <div class="text-xs opacity-90">{{ ! empty($sitio['horario']) ? 'Horario: '.$sitio['horario'] : 'Te responde el personal en turno' }}</div>
                </div>
                <button type="button" @click="abierto = false" class="text-2xl leading-none" aria-label="Cerrar">×</button>
            </div>
            @auth('cliente')
                <div x-ref="lista" class="flex-1 space-y-2 overflow-y-auto bg-stone-50 p-3">
                    <p x-show="!mensajes.length" class="mt-6 text-center text-sm text-stone-500">¿Tienes alguna duda sobre un dulce o tu pedido? Escríbenos.</p>
                    <template x-for="m in mensajes" :key="m.id">
                        <div class="flex" :class="m.de_tienda ? 'justify-start' : 'justify-end'">
                            <div class="max-w-[80%] rounded-2xl px-3 py-2 text-sm shadow-sm"
                                 :class="m.de_tienda ? 'rounded-bl-sm bg-white' : 'rounded-br-sm bg-[var(--primario)] text-white'">
                                <div x-show="m.de_tienda" class="text-[11px] font-semibold text-[var(--primario)]">{{ $nombre }}</div>
                                <div class="whitespace-pre-wrap break-words" x-text="m.cuerpo"></div>
                                <div class="mt-0.5 text-[11px] opacity-70" x-text="m.hora"></div>
                            </div>
                        </div>
                    </template>
                </div>
                <form @submit.prevent="enviar()" class="flex gap-2 border-t p-2">
                    <input x-model="texto" maxlength="1000" placeholder="Escribe tu mensaje…" class="!mt-0 flex-1">
                    <button class="rounded-lg bg-[var(--primario)] px-3 text-white" :disabled="!texto.trim() || enviando">➤</button>
                </form>
            @else
                <div class="m-auto p-6 text-center text-sm text-stone-600">
                    <div class="text-4xl">💬</div>
                    <p class="mt-2">Entra a tu cuenta para chatear con nosotros y dar seguimiento a tus pedidos.</p>
                    <a href="{{ route('tienda.login') }}" class="mt-3 inline-block rounded-lg bg-[var(--primario)] px-4 py-2 text-white">Entrar</a>
                    <a href="{{ route('tienda.registro') }}" class="mt-2 block text-[var(--primario)] underline">Crear cuenta</a>
                </div>
            @endauth
        </div>
        {{-- Aviso de respuesta nueva (cuando el chat está cerrado) --}}
        <div x-show="aviso && !abierto" x-cloak x-transition
             class="mb-3 ml-auto flex w-72 max-w-[calc(100vw-2rem)] cursor-pointer items-start gap-2 rounded-2xl bg-white p-3 shadow-xl ring-2 ring-[var(--primario)]"
             @click="alternar()">
            <div class="text-2xl">💬</div>
            <div class="min-w-0 flex-1">
                <div class="text-xs font-semibold text-[var(--primario)]">{{ $nombre }} te respondió</div>
                <div class="truncate text-sm" x-text="aviso"></div>
            </div>
            <button type="button" @click.stop="aviso = null" class="text-lg leading-none text-stone-400" aria-label="Cerrar aviso">×</button>
        </div>
        <button type="button" @click="alternar()" :class="noLeidos > 0 && !abierto && 'animate-bounce'"
                class="relative ml-auto flex h-14 w-14 items-center justify-center rounded-full bg-[var(--primario)] text-2xl text-white shadow-lg hover:opacity-90" aria-label="Chat">
            <span x-text="abierto ? '×' : '💬'"></span>
            <span x-show="noLeidos > 0 && !abierto" x-cloak class="absolute -right-1 -top-1 flex h-6 min-w-6 items-center justify-center rounded-full bg-red-600 px-1.5 text-xs font-bold text-white ring-2 ring-white" x-text="noLeidos"></span>
        </button>
    </div>
    <script>
    function chatTienda() {
        const conSesion = @js(auth('cliente')->check());
        const token = document.querySelector('meta[name=csrf-token]').content;
        return {
            abierto: false, mensajes: [], texto: '', enviando: false, noLeidos: 0, aviso: null,
            titulo: document.title, primera: true,
            iniciar() {
                if (!conSesion) return;
                this.cargar();
                // Abierto: revisa cada 5 s; cerrado: cada 10 s para avisar de respuestas.
                let n = 0;
                // Sockets: las respuestas llegan al instante; la consulta queda de respaldo (más espaciada si hay sockets).
                window.escuchar?.('cliente.' + @js(auth('cliente')->id()), (e) => {
                    if (e.tipo === 'chat') this.cargar();
                    window.dispatchEvent(new CustomEvent('cliente-aviso', { detail: e }));
                });
                setInterval(() => { n++; if (window.tiempoReal?.conectado ? n % 12 === 0 : (this.abierto || n % 2 === 0)) this.cargar(); }, 5000);
            },
            alternar() {
                this.abierto = !this.abierto;
                if (this.abierto && conSesion) { this.aviso = null; this.noLeidos = 0; document.title = this.titulo; this.cargar(); this.bajar(); }
            },
            async cargar() {
                const desde = this.mensajes.length ? this.mensajes[this.mensajes.length - 1].id : 0;
                const r = await fetch(@js(route('tienda.chat')) + `?desde=${desde}&abierto=${this.abierto ? 1 : 0}`, { headers: { Accept: 'application/json' } });
                if (!r.ok) return;
                const d = await r.json();
                this.agregar(d.mensajes);

                const antes = this.noLeidos;
                this.noLeidos = this.abierto ? 0 : d.no_leidos;
                if (!this.abierto && this.noLeidos > antes) {
                    const ultimo = [...this.mensajes].reverse().find(m => m.de_tienda);
                    this.aviso = ultimo ? ultimo.cuerpo : 'Tienes un mensaje nuevo';
                    document.title = `(${this.noLeidos}) ${this.titulo}`;
                    if (!this.primera) this.sonar();
                }
                this.primera = false;
            },
            // Tono corto de aviso (sin archivos de audio).
            sonar() {
                try {
                    const ctx = new (window.AudioContext || window.webkitAudioContext)();
                    const o = ctx.createOscillator(), g = ctx.createGain();
                    o.frequency.value = 880; g.gain.setValueAtTime(0.08, ctx.currentTime);
                    g.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + 0.35);
                    o.connect(g).connect(ctx.destination); o.start(); o.stop(ctx.currentTime + 0.35);
                } catch (e) {}
            },
            agregar(ms) {
                const ya = new Set(this.mensajes.map(m => m.id));
                const nuevos = ms.filter(m => !ya.has(m.id));
                if (nuevos.length) { this.mensajes.push(...nuevos); this.mensajes.sort((a, b) => a.id - b.id); this.bajar(); }
            },
            bajar() { this.$nextTick(() => { const l = this.$refs.lista; if (l) l.scrollTop = l.scrollHeight; }); },
            async enviar() {
                const cuerpo = this.texto.trim();
                if (!cuerpo || this.enviando) return;
                this.enviando = true;
                try {
                    const r = await fetch(@js(route('tienda.chat.enviar')), {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token },
                        body: JSON.stringify({ cuerpo }),
                    });
                    if (r.ok) { this.texto = ''; this.agregar([(await r.json()).mensaje]); }
                } finally { this.enviando = false; }
            },
        };
    }
    </script>
    @if (request()->routeIs('tienda.pedidos*', 'tienda.especiales.show'))
    <script>
        // En "Mis pedidos": si la tienda cambia el estado de un pedido, la página se actualiza sola.
        window.addEventListener('cliente-aviso', (e) => { if (['pedido', 'especial'].includes(e.detail?.tipo)) setTimeout(() => location.reload(), 500); });
    </script>
    @endif
</body>
</html>
