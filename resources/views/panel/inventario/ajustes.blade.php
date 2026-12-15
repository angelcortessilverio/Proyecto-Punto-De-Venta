@extends('layouts.panel')
@section('titulo', 'Ajustes, desempacar y empaquetar')

@section('contenido')
<div x-data="ajustes()" x-init="$refs.q.focus()" class="mx-auto max-w-3xl space-y-4">
    <div class="rounded-xl bg-white p-5 shadow-sm">
        <label class="block text-sm font-medium">
            {{ $puedeManual ? 'Escanea el código o escribe el nombre del producto' : 'Escanea el código de barras del producto' }}
            <input x-ref="q" x-model="q" @keydown.enter.prevent="buscar()" autocomplete="off"
                   class="w-full rounded-lg border-2 border-pink-400 px-4 py-3 font-mono text-xl" placeholder="Esperando escaneo…">
        </label>
        @unless ($puedeManual)
            <p class="mt-2 text-xs text-stone-500">Tu rol solo puede ajustar inventario escaneando. El dueño y el administrador pueden hacerlo sin escanear.</p>
        @endunless
        <ul x-show="opciones.length" x-cloak class="mt-2 divide-y rounded-lg border">
            <template x-for="o in opciones" :key="o.id">
                <li @click="elegir(o, 'manual')" class="flex cursor-pointer justify-between px-4 py-2 hover:bg-pink-50">
                    <span><b x-text="o.nombre"></b> <span class="text-stone-500" x-text="o.um"></span></span>
                    <span class="text-sm text-stone-500">stock <span x-text="o.stock"></span></span>
                </li>
            </template>
        </ul>
    </div>

    <p x-show="msg" x-cloak x-text="msg" class="rounded-lg px-4 py-3" :class="err ? 'bg-red-50 text-red-800' : 'bg-green-50 text-green-800'"></p>

    <template x-if="art">
        <div class="space-y-4 rounded-xl bg-white p-5 shadow-sm">
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <div>
                    <div class="text-lg font-semibold"><span x-text="art.nombre"></span> <span class="text-stone-500" x-text="art.um"></span></div>
                    <div class="font-mono text-xs text-stone-500" x-text="art.codigo"></div>
                </div>
                <span class="rounded-full px-2 py-0.5 text-xs" :class="metodo === 'escaneo' ? 'bg-blue-100 text-blue-800' : 'bg-amber-100 text-amber-800'"
                      x-text="metodo === 'escaneo' ? 'Por escaneo' : 'Manual'"></span>
            </div>
            <div class="grid grid-cols-3 gap-3 text-center text-sm">
                <div class="rounded-lg bg-stone-50 p-3"><div class="text-stone-500">Stock</div><div class="text-2xl font-semibold" x-text="art.stock"></div></div>
                <div class="rounded-lg bg-stone-50 p-3"><div class="text-stone-500">Apartado</div><div class="text-2xl font-semibold" x-text="art.apartado"></div></div>
                <div class="rounded-lg bg-stone-50 p-3"><div class="text-stone-500">Disponible</div><div class="text-2xl font-semibold" x-text="art.disponible"></div></div>
            </div>

            <div class="flex flex-wrap gap-2">
                <button type="button" x-show="art.contiene" @click="accion = 'desempacar'; cantidad = 1"
                        :class="accion === 'desempacar' ? 'border-pink-600 bg-pink-50' : ''" class="rounded-lg border-2 px-4 py-2 text-sm">📦 Desempacar</button>
                <button type="button" x-show="art.empaquetables.length" @click="accion = 'empaquetar'; destino = art.empaquetables[0].id; cantidad = 1"
                        :class="accion === 'empaquetar' ? 'border-pink-600 bg-pink-50' : ''" class="rounded-lg border-2 px-4 py-2 text-sm">🎁 Empaquetar</button>
                <button type="button" @click="accion = 'conteo'; cantidad = art.stock"
                        :class="accion === 'conteo' ? 'border-pink-600 bg-pink-50' : ''" class="rounded-lg border-2 px-4 py-2 text-sm">🔢 Conteo físico</button>
                <button type="button" @click="accion = 'merma'; cantidad = 1"
                        :class="accion === 'merma' ? 'border-pink-600 bg-pink-50' : ''" class="rounded-lg border-2 px-4 py-2 text-sm">🗑 Merma (dañado, caducado)</button>
            </div>

            <form x-show="accion" @submit.prevent="aplicar()" class="space-y-3 border-t pt-4">
                <p class="text-sm text-stone-600" x-show="accion === 'desempacar'">Cada uno contiene <b x-text="art.contiene"></b>. ¿Cuántos abres?</p>
                <div x-show="accion === 'empaquetar'" class="space-y-2">
                    <label class="block text-sm">Armar
                        <select x-model.number="destino">
                            <template x-for="d in art.empaquetables" :key="d.id"><option :value="d.id" x-text="d.nombre"></option></template>
                        </select>
                    </label>
                    <p class="text-sm text-stone-600" x-text="empaqueTexto()"></p>
                </div>
                <p class="text-sm text-stone-600" x-show="accion === 'conteo'">Escribe cuántos contaste físicamente; el sistema ajusta la diferencia.</p>
                <p class="text-sm text-stone-600" x-show="accion === 'merma'">¿Cuántos se dan de baja?</p>
                <div class="grid gap-3 sm:grid-cols-3">
                    <label class="block text-sm"><span x-text="accion === 'empaquetar' ? '¿Cuántos se usan?' : 'Cantidad'"></span>
                        <input x-ref="cant" x-model.number="cantidad" type="number" step="0.001" min="0" required class="text-xl">
                    </label>
                    <label class="block text-sm sm:col-span-2" x-show="accion !== 'desempacar' && accion !== 'empaquetar'">Motivo / nota
                        <input x-model="nota" maxlength="200" placeholder="Ej. se rompió la bolsa">
                    </label>
                </div>
                <div class="flex gap-2">
                    <button class="rounded-lg bg-pink-600 px-5 py-2.5 font-medium text-white hover:bg-pink-700" :disabled="enviando">Aplicar</button>
                    <button type="button" class="rounded-lg border px-4" @click="limpiar()">Cancelar</button>
                </div>
            </form>
        </div>
    </template>

    <p class="text-right text-sm"><a href="{{ route('panel.movimientos') }}" class="text-pink-700 hover:underline">Ver historial de movimientos →</a></p>
</div>

<script>
function ajustes() {
    const token = document.querySelector('meta[name=csrf-token]').content;
    return {
        q: '', opciones: [], art: null, metodo: 'escaneo', codigo: null,
        accion: null, cantidad: 1, destino: null, nota: '', msg: '', err: false, enviando: false,

        empaqueTexto() {
            const d = this.art?.empaquetables.find(x => x.id === this.destino); const n = Number(this.cantidad) || 0;
            if (!d || !n) return '';
            const total = n * d.por_origen, k = Math.floor((total + d.por_origen * 0.0006) / d.por_paquete + 1e-9), resto = Math.round((total - k * d.por_paquete) * 1000) / 1000;
            if (k < 1) return `No alcanza: hacen falta ${d.por_paquete}.`;
            const parte = !d.sueltas && !d.a_piezas && resto > 0;
            const usan = d.sueltas ? k * d.por_paquete : parte ? Math.round(k * d.por_paquete / d.por_origen * 1000) / 1000 : n;
            return `Con ${usan} ${this.art.um.toLowerCase()}(s) salen ${k} × ${d.nombre}` + (d.sueltas || resto <= 0 ? '.' : d.a_piezas ? ` y sobran ${resto}, que pasan a piezas sueltas.` : ` y quedan ${resto} sin empaquetar (no se descuentan).`);
        },

        limpiar() { this.art = null; this.accion = null; this.nota = ''; this.$nextTick(() => this.$refs.q.focus()); },

        async buscar() {
            const q = this.q.trim(); this.q = '';
            if (!q) return;
            this.opciones = []; this.msg = '';
            const r = await fetch(@js(route('panel.inventario.buscar')) + '?q=' + encodeURIComponent(q), { headers: { Accept: 'application/json' } });
            const d = await r.json();
            if (!r.ok) { this.err = true; this.msg = d.message; this.art = null; return; }
            if (d.metodo === 'escaneo') return this.elegir(d.resultados[0], 'escaneo', q);
            if (!d.resultados.length) { this.err = true; this.msg = `No se encontró "${q}".`; return; }
            this.opciones = d.resultados;
        },

        elegir(o, metodo, codigo = null) {
            this.art = o; this.metodo = metodo; this.codigo = codigo; this.opciones = [];
            this.accion = o.contiene ? 'desempacar' : 'conteo';
            this.cantidad = this.accion === 'conteo' ? o.stock : 1;
            this.$nextTick(() => { this.$refs.cant?.focus(); this.$refs.cant?.select(); });
        },

        async aplicar() {
            if (this.enviando) return;
            this.enviando = true;
            try {
                const r = await fetch(@js(route('panel.inventario.aplicar')), {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token },
                    body: JSON.stringify({ metodo: this.metodo, codigo: this.codigo, articulo_id: this.art.id,
                                           accion: this.accion, cantidad: this.cantidad, destino_id: this.destino, nota: this.nota }),
                });
                const d = await r.json();
                this.err = !r.ok;
                this.msg = d.message || (d.errors ? Object.values(d.errors).flat().join(' ') : 'Error');
                if (r.ok) this.limpiar();
            } finally { this.enviando = false; }
        },
    };
}
</script>
@endsection
