@extends('layouts.panel')
@section('titulo', 'Mensajes de clientes')

@section('contenido')
<div x-data="bandeja({{ $inicial }})" x-init="iniciar()" class="grid h-[calc(100vh-9rem)] min-h-[28rem] gap-4 md:grid-cols-[18rem_1fr]">
    {{-- Conversaciones --}}
    <aside class="overflow-y-auto rounded-xl bg-white shadow-sm" :class="actual && 'hidden md:block'">
        <div class="sticky top-0 border-b bg-white px-4 py-3 text-sm font-semibold">Conversaciones</div>
        <template x-for="c in convs" :key="c.id">
            <button type="button" @click="abrir(c.id)" class="block w-full border-b px-4 py-3 text-left hover:bg-stone-50"
                    :class="actual === c.id && 'bg-pink-50'">
                <div class="flex items-center justify-between gap-2">
                    <b class="truncate" x-text="c.cliente"></b>
                    <span x-show="c.no_leidos" class="rounded-full bg-pink-600 px-2 text-xs text-white" x-text="c.no_leidos"></span>
                </div>
                <div class="truncate text-xs text-stone-500"><span x-show="c.ultimo_de_tienda">Tú: </span><span x-text="c.ultimo"></span></div>
                <div class="text-[11px] text-stone-400" x-text="c.hora"></div>
            </button>
        </template>
        <p x-show="!convs.length" class="p-4 text-sm text-stone-500">Aún no hay mensajes de clientes.</p>
    </aside>

    {{-- Conversación abierta --}}
    <section class="flex min-h-0 flex-col rounded-xl bg-white shadow-sm" :class="!actual && 'hidden md:flex'">
        <template x-if="!actual">
            <div class="m-auto text-center text-stone-400"><div class="text-5xl">💬</div>Elige una conversación</div>
        </template>
        <template x-if="actual">
            <div class="flex min-h-0 flex-1 flex-col">
                <div class="flex flex-wrap items-center gap-3 border-b px-4 py-3">
                    <button type="button" class="md:hidden" @click="actual = null">←</button>
                    <div>
                        <div class="font-semibold" x-text="cliente.nombre"></div>
                        <div class="text-xs text-stone-500"><span x-text="cliente.telefono"></span> · <span x-text="cliente.correo"></span></div>
                    </div>
                    <div class="ml-auto flex flex-wrap gap-1">
                        <template x-for="p in pedidos" :key="p.folio">
                            <a :href="p.url" class="rounded-full border border-pink-200 px-2 py-0.5 text-xs text-pink-700 hover:bg-pink-50" x-text="`Pedido ${p.folio}`"></a>
                        </template>
                    </div>
                </div>
                <div x-ref="lista" class="flex-1 space-y-2 overflow-y-auto bg-stone-50 p-4">
                    <template x-for="m in mensajes" :key="m.id">
                        <div class="flex" :class="m.de_tienda ? 'justify-end' : 'justify-start'">
                            <div class="max-w-[75%] rounded-2xl px-3 py-2 text-sm shadow-sm"
                                 :class="m.de_tienda ? 'rounded-br-sm bg-pink-600 text-white' : 'rounded-bl-sm bg-white'">
                                <div class="whitespace-pre-wrap break-words" x-text="m.cuerpo"></div>
                                <div class="mt-0.5 text-[11px] opacity-70"><span x-show="m.de_tienda" x-text="m.autor + ' · '"></span><span x-text="m.hora"></span><span x-show="m.de_tienda && m.leido"> · visto</span></div>
                            </div>
                        </div>
                    </template>
                </div>
                <form @submit.prevent="enviar()" class="flex gap-2 border-t p-3">
                    <textarea x-model="texto" @keydown.enter.prevent="if (!$event.shiftKey) enviar(); else texto += '\n'" rows="1" maxlength="1000"
                              placeholder="Escribe tu respuesta… (Enter envía)" class="!mt-0 flex-1 resize-none"></textarea>
                    <button class="rounded-lg bg-pink-600 px-4 font-medium text-white hover:bg-pink-700" :disabled="!texto.trim() || enviando">Enviar</button>
                </form>
            </div>
        </template>
    </section>
</div>

<script>
function bandeja(inicial) {
    const token = document.querySelector('meta[name=csrf-token]').content;
    const get = (url) => fetch(url, { headers: { Accept: 'application/json', 'X-Sondeo': '1' } }).then(r => r.ok ? r.json() : Promise.reject(r));
    const urlMsgs = (id) => @js(url('panel/mensajes')) + '/' + id;
    return {
        convs: [], actual: null, mensajes: [], cliente: {}, pedidos: [], texto: '', enviando: false,
        iniciar() {
            this.cargarConvs();
            if (inicial) this.abrir(inicial);
            const refrescar = () => { this.cargarConvs(); this.actual && this.cargarMensajes(); };
            // Con sockets llega al instante; la consulta cada 5 s queda de respaldo (cada 30 s si hay sockets).
            window.addEventListener('panel-aviso', e => { if (e.detail?.tipo === 'chat') refrescar(); });
            let n = 0;
            setInterval(() => { n++; if (!window.tiempoReal?.conectado || n % 6 === 0) refrescar(); }, 5000);
        },
        async cargarConvs() { this.convs = (await get(@js(route('panel.chat.conversaciones')))).conversaciones; },
        async abrir(id) {
            this.actual = id; this.mensajes = [];
            await this.cargarMensajes();
            this.cargarConvs();
        },
        async cargarMensajes() {
            const id = this.actual;
            const desde = this.mensajes.length ? this.mensajes[this.mensajes.length - 1].id : 0;
            const d = await get(urlMsgs(id) + '?desde=' + desde);
            if (id !== this.actual) return;
            this.cliente = d.cliente; this.pedidos = d.pedidos;
            this.agregar(d.mensajes);
            // Al abrir/recibir mensajes quedan marcados como leídos: el contador del menú se actualiza al momento.
            if (d.mensajes.length) window.dispatchEvent(new CustomEvent('avisos-revisar'));
        },
        agregar(ms) { const ya = new Set(this.mensajes.map(m => m.id)); const nuevos = ms.filter(m => !ya.has(m.id)); if (nuevos.length) { this.mensajes.push(...nuevos); this.mensajes.sort((a, b) => a.id - b.id); this.bajar(); } },
        bajar() { this.$nextTick(() => { const l = this.$refs.lista; if (l) l.scrollTop = l.scrollHeight; }); },
        async enviar() {
            const cuerpo = this.texto.trim();
            if (!cuerpo || this.enviando) return;
            this.enviando = true;
            try {
                const r = await fetch(urlMsgs(this.actual), {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token },
                    body: JSON.stringify({ cuerpo }),
                });
                if (r.ok) { this.texto = ''; this.agregar([(await r.json()).mensaje]); this.cargarConvs(); }
            } finally { this.enviando = false; }
        },
    };
}
</script>
@endsection
