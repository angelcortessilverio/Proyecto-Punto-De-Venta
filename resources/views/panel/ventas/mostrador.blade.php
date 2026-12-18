@extends('layouts.panel')
@section('titulo', 'Vender')

@section('contenido')
<div x-data="mostrador()" x-init="iniciar()" @keydown.window.f2.prevent="abrirCobro()" @keydown.window.f4.prevent="nuevaCuenta()" @keydown.window.escape="cobrando ? cerrarCobro() : null"
     class="grid gap-6 lg:grid-cols-3">

    {{-- Ticket --}}
    <div class="space-y-4 lg:col-span-2">
        {{-- Cuentas abiertas: cobrar a otro cliente mientras uno espera --}}
        <div class="flex flex-wrap items-center gap-2">
            <template x-for="(c, i) in cuentas" :key="c.id">
                <button type="button" @click="cambiar(c.id)" :disabled="cobrando"
                        :class="c.id === activa ? 'border-pink-600 bg-pink-600 text-white' : 'border-stone-200 bg-white hover:border-pink-300'"
                        class="rounded-lg border-2 px-3 py-1.5 text-left text-sm">
                    <span class="font-semibold" x-text="nombreCuenta(c)"></span>
                    <span class="ml-1 opacity-75" x-show="c.renglones.length" x-text="dinero(totalDe(c))"></span>
                </button>
            </template>
            <button type="button" @click="nuevaCuenta()" x-show="renglones.length" :disabled="cobrando"
                    class="rounded-lg border-2 border-dashed border-pink-300 px-3 py-1.5 text-sm font-medium text-pink-700 hover:bg-pink-50">⏸ Dejar en espera y atender otro (F4)</button>
            <input x-show="cuentas.length > 1 || renglones.length" x-model="actual.referencia" maxlength="30" placeholder="Nombre o seña del cliente (opcional)"
                   @keydown.enter.prevent="enfocar()" class="!mt-0 ml-auto !w-64 text-sm">
        </div>
        <div class="relative rounded-xl bg-white p-4 shadow-sm">
            <input x-ref="codigo" x-model="codigo" @keydown.enter.prevent="buscar()" @keydown.down.prevent="sel = Math.min(sel + 1, opciones.length - 1)"
                   @keydown.up.prevent="sel = Math.max(sel - 1, 0)" autocomplete="off" :disabled="cobrando"
                   class="w-full rounded-lg border-2 border-pink-400 px-4 py-3 font-mono text-2xl focus:border-pink-600"
                   placeholder="Escanea o escribe el nombre y Enter…">
            <ul x-show="opciones.length" x-cloak class="absolute inset-x-4 z-10 mt-1 max-h-80 overflow-auto rounded-lg border bg-white shadow-lg">
                <template x-for="(o, i) in opciones" :key="o.id">
                    <li @click="agregar(o)" :class="i === sel ? 'bg-pink-50' : ''" class="flex cursor-pointer justify-between px-4 py-2 hover:bg-pink-50">
                        <span><b x-text="o.nombre"></b> <span class="text-stone-500" x-text="o.um"></span></span>
                        <span><span x-text="dinero(o.precio)"></span> <span class="ml-2 text-xs text-stone-400">disp. <span x-text="o.disponible"></span></span></span>
                    </li>
                </template>
            </ul>
            <p x-show="aviso" x-text="aviso" class="mt-2 text-sm text-red-600"></p>
        </div>

        <div class="overflow-x-auto rounded-xl bg-white shadow-sm">
            <table class="w-full text-sm">
                <thead class="bg-stone-50 text-left text-stone-500">
                    <tr class="[&>th]:px-3 [&>th]:py-2"><th>Producto</th><th class="w-32 text-center">Cantidad</th><th class="text-right">Precio</th><th class="text-right">Importe</th><th></th></tr>
                </thead>
                <tbody class="divide-y divide-stone-100">
                    <template x-for="(r, i) in renglones" :key="r.id">
                        <tr class="[&>td]:px-3 [&>td]:py-2" :class="r.cantidad > r.disponible && 'bg-red-50'">
                            <td><div class="flex items-center gap-3">
                                <img x-show="r.imagen" :src="r.imagen" :alt="r.nombre" class="h-14 w-14 shrink-0 rounded-lg border border-stone-200 bg-white object-contain">
                                <div x-show="!r.imagen" class="flex h-14 w-14 shrink-0 items-center justify-center rounded-lg bg-stone-100 text-2xl text-stone-300">🍬</div>
                                <div><b x-text="r.nombre"></b> <span class="text-stone-500" x-text="r.um"></span>
                                    <div x-show="r.a_granel" class="mt-1 flex flex-wrap items-center gap-1 text-xs">
                                        <template x-for="[t, v] in [['¼', 0.25], ['½', 0.5], ['¾', 0.75], ['1', 1]]" :key="t">
                                            <button type="button" class="rounded border px-2 py-0.5 hover:bg-pink-50" @click="r.monto = null; r.cantidad = v" x-text="t"></button>
                                        </template>
                                        <span class="text-stone-500">o por $</span>
                                        <input type="number" min="0" step="any" :value="r.monto ?? ''" @input="porMonto(r, $event.target.value)" placeholder="monto" class="!mt-0 !w-20 !px-1 text-center">
                                    </div>
                                    <div x-show="r.a_granel" class="mt-1 text-xs font-semibold text-pink-700">Entregar: <span x-text="entrega(r)"></span></div></div></div>
                                <div x-show="r.cantidad > r.disponible" class="text-xs text-red-600">Solo hay <span x-text="r.disponible"></span> disponibles</div></td>
                            <td>
                                <div class="flex items-center justify-center gap-1">
                                    <button type="button" class="h-8 w-8 rounded border" @click="r.monto = null; r.cantidad > 1 ? r.cantidad-- : quitar(i)">−</button>
                                    <input type="number" min="0.001" step="any" x-model.number="r.cantidad" @input="r.monto = null" class="!mt-0 w-16 !px-1 text-center">
                                    <button type="button" class="h-8 w-8 rounded border" @click="r.monto = null; r.cantidad++">+</button>
                                </div>
                            </td>
                            <td class="text-right"><span x-text="dinero(pu(r))"></span><div x-show="pu(r) < r.precio" class="text-xs text-green-700">mayoreo</div><div x-show="hayOferta(r)" class="text-xs font-medium text-green-700" x-text="ofertaTexto(r)"></div><div x-show="r.promo" class="text-xs text-pink-700" x-text="r.promo"></div><div x-show="r.precio < r.precio_normal" class="text-xs text-stone-400 line-through" x-text="dinero(r.precio_normal)"></div></td>
                            <td class="text-right font-medium" x-text="dinero(linea(r))"></td>
                            <td class="text-right"><button type="button" class="text-red-600" @click="quitar(i)" title="Quitar">✕</button></td>
                        </tr>
                    </template>
                    <tr x-show="!renglones.length"><td colspan="5" class="px-3 py-10 text-center text-stone-400">Escanea un producto para empezar</td></tr>
                </tbody>
            </table>
        </div>
    </div>

    {{-- Total y cobro --}}
    <div class="space-y-4">
        <div class="rounded-xl bg-stone-900 p-6 text-white shadow-sm">
            <div class="text-sm text-stone-400">Total</div>
            <div class="text-5xl font-semibold" x-text="dinero(total)"></div>
            <div class="mt-1 text-sm text-stone-400"><span x-text="piezas"></span> artículos</div>
            <button type="button" @click="abrirCobro()" :disabled="!renglones.length"
                    class="mt-5 w-full rounded-lg bg-pink-600 py-3 text-lg font-medium hover:bg-pink-500">Cobrar (F2)</button>
            <button type="button" @click="if (confirm('¿Vaciar el ticket?')) cerrarCuenta()" x-show="renglones.length"
                    class="mt-2 w-full rounded-lg py-2 text-sm text-stone-400 hover:text-white">Vaciar ticket</button>
        </div>

        <div x-show="ultima" x-cloak class="rounded-xl bg-green-50 p-4 text-green-900 shadow-sm">
            <div class="font-semibold">Venta <span x-text="ultima?.folio"></span> registrada</div>
            <div class="text-sm">Total <span x-text="dinero(ultima?.total)"></span> · Cambio <b class="text-lg" x-text="dinero(ultima?.cambio)"></b></div>
            <div class="mt-2 flex flex-wrap gap-x-4 text-sm"><a :href="ultima?.ticket + '?ver=1'" target="_blank" class="underline">👁 Ver ticket</a><a :href="ultima?.ticket" target="_blank" class="font-semibold underline">🖨 Imprimir ticket</a></div>
        </div>
    </div>

    {{-- Ventana de cobro --}}
    <div x-show="cobrando" x-cloak class="fixed inset-0 z-40 flex items-center justify-center bg-black/50 p-4">
        <form @submit.prevent="cobrar()" class="w-full max-w-md space-y-4 rounded-2xl bg-white p-6 shadow-xl">
            <div class="flex items-baseline justify-between">
                <h2 class="text-lg font-semibold">Cobrar</h2>
                <div class="text-3xl font-semibold" x-text="dinero(total)"></div>
            </div>
            <div class="grid grid-cols-3 gap-2">
                <template x-for="m in ['efectivo','tarjeta','transferencia']" :key="m">
                    <button type="button" @click="metodo = m; m === 'efectivo' && $nextTick(() => $refs.recibido.select())"
                            :class="metodo === m ? 'border-pink-600 bg-pink-50 text-pink-800' : 'border-stone-200'"
                            class="rounded-lg border-2 py-2 text-sm font-medium capitalize" x-text="m"></button>
                </template>
            </div>
            <div x-show="metodo === 'efectivo'">
                <label class="block text-sm font-medium">Recibido
                    <input x-ref="recibido" x-model.number="recibido" type="number" step="0.01" min="0" class="text-3xl">
                </label>
                <div class="mt-2 flex flex-wrap gap-2">
                    <template x-for="b in billetes" :key="b">
                        <button type="button" class="rounded border px-3 py-1 text-sm" @click="recibido = b" x-text="dinero(b)"></button>
                    </template>
                </div>
                <div class="mt-3 flex justify-between text-lg" :class="cambio < 0 ? 'text-red-600' : 'text-green-700'">
                    <span x-text="cambio < 0 ? 'Falta' : 'Cambio'"></span><b x-text="dinero(Math.abs(cambio))"></b>
                </div>
            </div>
            <p x-show="error" x-text="error" class="rounded-lg bg-red-50 p-2 text-sm text-red-700"></p>
            <div class="flex gap-2">
                <button class="flex-1 rounded-lg bg-pink-600 py-3 font-medium text-white hover:bg-pink-700" :disabled="enviando || (metodo === 'efectivo' && cambio < 0)">Confirmar cobro</button>
                <button type="button" class="rounded-lg border px-4" @click="cerrarCobro()">Cancelar (Esc)</button>
            </div>
        </form>
    </div>
</div>

<script>
function mostrador() {
    const token = document.querySelector('meta[name=csrf-token]').content;
    const fmt = new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' });

    return {
        codigo: '', opciones: [], sel: 0, aviso: '',
        cuentas: [{ id: 1, referencia: '', renglones: [] }], activa: 1, cobrando: false, metodo: 'efectivo', recibido: 0,
        error: '', enviando: false, ultima: null,

        // Cada cliente atendido tiene su cuenta; «renglones» es siempre la que está en pantalla.
        get actual() { return this.cuentas.find(c => c.id === this.activa) || this.cuentas[0]; },
        get renglones() { return this.actual.renglones; },
        set renglones(v) { this.actual.renglones = v; },

        // Las cuentas en espera se guardan en esta PC, para no perderlas si se recarga la página o se cambia de sección.
        iniciar() {
            const clave = @js('mostrador-cuentas-'.(auth()->user()->sucursal_id ?? 0));
            try {
                const g = JSON.parse(localStorage.getItem(clave));
                if (g?.cuentas?.length) { this.cuentas = g.cuentas; this.activa = g.activa; this.actualizar(); }
            } catch (e) {}
            const guardar = () => localStorage.setItem(clave, JSON.stringify({ cuentas: this.cuentas, activa: this.activa }));
            this.$watch('cuentas', guardar);
            this.$watch('activa', guardar);
            this.enfocar();
        },
        nombreCuenta(c) { return c.referencia?.trim() || `Cliente ${c.id}`; },
        totalDe(c) { return Math.round(c.renglones.reduce((s, r) => s + this.linea(r), 0) * 100) / 100; },
        // Espera a que terminen los escaneos pendientes para que no caigan en la cuenta equivocada.
        cambiar(id) { this.cola = this.cola.then(() => this.ir(id)); },
        nuevaCuenta() {
            if (this.cobrando) return;
            this.cola = this.cola.then(() => {
                if (!this.renglones.length) return;
                const vacia = this.cuentas.find(c => !c.renglones.length);
                if (vacia) return this.ir(vacia.id);
                const id = Math.max(...this.cuentas.map(c => c.id)) + 1;
                this.cuentas.push({ id, referencia: '', renglones: [] });
                this.ir(id);
            });
        },
        ir(id) {
            // Una cuenta vacía que se abandona no se queda ocupando lugar.
            const dejo = this.actual;
            this.activa = id;
            if (dejo.id !== id && !dejo.renglones.length) this.cuentas = this.cuentas.filter(c => c.id !== dejo.id);
            this.opciones = []; this.aviso = ''; this.ultima = null;
            this.actualizar();
            this.enfocar();
        },
        cerrarCuenta() {
            if (this.cuentas.length === 1) { this.cuentas = [{ id: 1, referencia: '', renglones: [] }]; this.activa = 1; }
            else { this.cuentas = this.cuentas.filter(c => c.id !== this.activa); this.activa = this.cuentas[0].id; this.actualizar(); }
            this.enfocar();
        },
        // Precios y existencias pudieron cambiar mientras la cuenta esperaba.
        async actualizar() {
            for (const r of this.renglones) {
                try {
                    const d = await (await fetch(@js(route('panel.venta.buscar')) + '?q=' + encodeURIComponent(r.codigo), { headers: { Accept: 'application/json' } })).json();
                    const nuevo = d.resultados?.find(x => x.id === r.id);
                    if (nuevo) Object.assign(r, nuevo);
                } catch (e) {}
            }
        },

        // Precio unitario con mayoreo: el escalón más alto alcanzado por la cantidad.
        pu(r) { let p = r.precio; for (const [desde, precio] of (r.mayoreo || [])) if (Number(r.cantidad) >= desde) p = Math.min(p, precio); return p; },
        // Total del renglón con ofertas «N por $X»: por cada grupo completo de N se cobra el paquete y las que sobran a precio unitario.
        linea(r) {
            if (r.monto > 0) return Number(r.monto);
            const q = Number(r.cantidad) || 0, u = this.pu(r); let t = u * q;
            for (const [n, p] of (r.paquetes || [])) if (q >= n) { const k = Math.floor(q / n + 1e-9); t = Math.min(t, k * p + (q - k * n) * u); }
            return Math.round(t * 100) / 100;
        },
        // A granel: «$10 de producto» → cuánto se entrega; el cobro queda exactamente en el monto.
        porMonto(r, v) {
            v = Number(v);
            if (!(v > 0)) { r.monto = null; return; }
            r.monto = v;
            r.cantidad = Math.round(v / r.precio * 1000) / 1000;
        },
        entrega(r) {
            const q = Number(r.cantidad) || 0;
            return r.contenido ? `${Math.round(q * r.contenido.n * 10) / 10} ${r.contenido.u}` : `${q}`;
        },
        hayOferta(r) { if (r.monto > 0) return false; return this.linea(r) < Math.round(this.pu(r) * (Number(r.cantidad) || 0) * 100) / 100 - 0.001; },
        ofertaTexto(r) { const q = Number(r.cantidad) || 0; const o = (r.paquetes || []).filter(([n]) => q >= n).sort((a, b) => b[0] - a[0])[0]; return o ? `Oferta ${o[0]} por $${o[1]}` : 'Oferta'; },
        get total() { return Math.round(this.renglones.reduce((s, r) => s + this.linea(r), 0) * 100) / 100; },
        get piezas() { return this.renglones.reduce((s, r) => s + Number(r.cantidad), 0); },
        get cambio() { return Math.round((Number(this.recibido) - this.total) * 100) / 100; },
        get billetes() {
            const t = this.total, sug = [t];
            for (const b of [20, 50, 100, 200, 500, 1000]) if (b > t) sug.push(b);
            return [...new Set(sug)].slice(0, 5);
        },

        dinero(n) { return fmt.format(n || 0); },
        enfocar() { this.$nextTick(() => this.$refs.codigo.focus()); },

        cola: Promise.resolve(),

        // Enter: toma lo escrito, limpia el campo de inmediato (para el siguiente escaneo)
        // y procesa las búsquedas en orden, aunque se escanee muy rápido.
        buscar() {
            if (this.cobrando) return;
            const q = this.codigo.trim();
            this.codigo = '';
            if (!q) {
                if (this.opciones.length) this.agregar(this.opciones[this.sel]);
                return;
            }
            this.cola = this.cola.then(() => this.procesar(q)).catch(() => { this.aviso = 'Error de conexión al buscar.'; });
        },

        async procesar(q) {
            this.aviso = ''; this.opciones = [];
            const r = await fetch(@js(route('panel.venta.buscar')) + '?q=' + encodeURIComponent(q), { headers: { Accept: 'application/json' } });
            const datos = await r.json();
            if (datos.exacto || datos.resultados.length === 1) return this.agregar(datos.resultados[0]);
            if (!datos.resultados.length) { this.aviso = datos.aviso || `No se encontró "${q}".`; return; }
            this.opciones = datos.resultados; this.sel = 0;
            this.aviso = 'Elige con ↑ ↓ y Enter, o haz clic.';
        },

        agregar(o) {
            const r = this.renglones.find(x => x.id === o.id);
            if (r) { r.monto = null; r.cantidad++; r.disponible = o.disponible; }
            else this.renglones.push({ ...o, cantidad: 1 });
            this.aviso = (r?.cantidad ?? 1) > o.disponible ? `Ojo: de ${o.nombre} solo hay ${o.disponible} disponibles.` : '';
            this.opciones = []; this.ultima = null;
            this.enfocar();
        },
        quitar(i) { this.renglones.splice(i, 1); this.enfocar(); },

        abrirCobro() {
            if (!this.renglones.length || this.cobrando) return;
            this.cobrando = true; this.opciones = []; this.error = ''; this.metodo = 'efectivo'; this.recibido = this.total;
            this.$nextTick(() => this.$refs.recibido.select());
        },
        cerrarCobro() { this.cobrando = false; this.enfocar(); },

        async cobrar() {
            if (this.enviando) return;
            this.enviando = true; this.error = '';
            try {
                const r = await fetch(@js(route('panel.ventas.store')), {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token },
                    body: JSON.stringify({
                        renglones: this.renglones.map(x => ({ articulo_id: x.id, cantidad: x.cantidad, monto: x.monto > 0 ? x.monto : null })),
                        metodo_pago: this.metodo,
                        recibido: this.metodo === 'efectivo' ? this.recibido : null,
                    }),
                });
                const datos = await r.json();
                if (!r.ok) { this.error = datos.message || 'No se pudo cobrar.'; return; }
                this.ultima = datos;
                this.cerrarCuenta();
                this.cerrarCobro();
            } catch (e) {
                this.error = 'Error de conexión. Intenta de nuevo.';
            } finally {
                this.enviando = false;
            }
        },
    };
}
</script>
@endsection
