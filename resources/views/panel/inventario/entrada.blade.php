@extends('layouts.panel')
@section('titulo', 'Entrada de mercancía')

@section('contenido')
<div x-data="entrada(@js($recientes), @js($puedeCrear ? route('panel.productos.create') : null))" x-init="enfocar()" class="grid gap-6 lg:grid-cols-5">
    <div class="space-y-4 lg:col-span-3">
        <div class="rounded-xl bg-white p-5 shadow-sm">
            <label class="block">
                <span class="text-sm font-medium">{{ $puedeCrear ? 'Escanea el código o escribe el nombre del producto' : 'Escanea el código de barras' }}</span>
                <input x-ref="codigo" x-model="codigo" @keydown.enter.prevent="buscar()" autocomplete="off"
                       class="mt-1 w-full rounded-lg border-2 border-pink-400 px-4 py-3 font-mono text-2xl focus:border-pink-600"
                       placeholder="Esperando escaneo…">
            </label>
            <label class="mt-3 flex items-center gap-2 text-sm">
                <input type="checkbox" x-model="rapido"> Modo rápido: cada escaneo suma 1 sin preguntar cantidad
            </label>
        </div>

        <ul x-show="opciones.length" x-cloak class="divide-y rounded-xl border bg-white shadow-sm">
            <template x-for="o in opciones" :key="o.id">
                <li @click="elegir(o)" class="flex cursor-pointer justify-between gap-3 px-4 py-2 hover:bg-pink-50">
                    <span><b x-text="o.nombre"></b> <span class="text-stone-500" x-text="o.um"></span></span>
                    <span class="text-sm text-stone-500">stock <span x-text="o.stock"></span></span>
                </li>
            </template>
        </ul>

        <template x-if="mensaje">
            <div class="rounded-lg px-4 py-3" :class="error ? 'bg-red-50 text-red-800' : 'bg-green-50 text-green-800'">
                <span x-text="mensaje"></span>
                <template x-if="noEncontrado && urlCrear">
                    <a :href="urlCrear + '?codigo=' + encodeURIComponent(noEncontrado)" class="ml-2 font-medium underline">Dar de alta este código</a>
                </template>
            </div>
        </template>

        <template x-if="articulo && !rapido">
            <form @submit.prevent="registrar()" class="rounded-xl bg-white p-5 shadow-sm">
                <div class="text-lg font-semibold" x-text="articulo.nombre"></div>
                <div class="text-sm text-stone-500"><span x-text="articulo.um"></span> · <span class="font-mono" x-text="articulo.codigo"></span> · stock actual <b x-text="articulo.stock"></b></div>
                <div class="mt-4 grid grid-cols-2 gap-3">
                    <label class="block text-sm">Cantidad que llegó
                        <input x-ref="cantidad" x-model.number="cantidad" type="number" step="0.001" min="0.001" required class="text-xl">
                    </label>
                    <label class="block text-sm">Costo por unidad
                        <input x-model.number="costo" type="number" step="0.01" min="0" class="text-xl">
                    </label>
                </div>
                <div class="mt-4 flex gap-2">
                    <button class="rounded-lg bg-pink-600 px-5 py-2.5 font-medium text-white hover:bg-pink-700" :disabled="enviando">Registrar entrada</button>
                    <button type="button" class="rounded-lg border px-4" @click="limpiar()">Cancelar</button>
                </div>
            </form>
        </template>
    </div>

    <div class="rounded-xl bg-white p-5 shadow-sm lg:col-span-2">
        <h2 class="font-semibold">Entradas de hoy</h2>
        <ul class="mt-3 divide-y divide-stone-100 text-sm">
            <template x-for="r in recientes" :key="r.id">
                <li class="flex justify-between gap-2 py-2">
                    <div>
                        <div class="font-medium"><span x-text="r.nombre"></span> <span class="text-stone-500" x-text="r.um"></span></div>
                        <div class="text-xs text-stone-500"><span x-text="r.hora"></span> · <span x-text="r.usuario"></span></div>
                    </div>
                    <div class="text-right">
                        <div class="font-semibold text-green-700">+<span x-text="r.cantidad"></span></div>
                        <div class="text-xs text-stone-500">stock <span x-text="r.stock"></span></div>
                    </div>
                </li>
            </template>
            <li x-show="!recientes.length" class="py-2 text-stone-500">Aún no hay entradas hoy.</li>
        </ul>
    </div>
</div>

<script>
function entrada(recientes, urlCrear) {
    const token = document.querySelector('meta[name=csrf-token]').content;
    const post = (url, datos) => fetch(url, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token },
        body: JSON.stringify(datos),
    });

    return {
        recientes, urlCrear,
        codigo: '', articulo: null, cantidad: 1, costo: null, opciones: [], manual: false,
        rapido: localStorage.getItem('entradaRapida') === '1',
        mensaje: '', error: false, noEncontrado: null, enviando: false,

        init() { this.$watch('rapido', v => localStorage.setItem('entradaRapida', v ? '1' : '0')); },
        enfocar() { this.$nextTick(() => this.$refs.codigo.focus()); },
        limpiar() { this.articulo = null; this.codigo = ''; this.enfocar(); },
        avisar(texto, error = false) { this.mensaje = texto; this.error = error; },

        cola: Promise.resolve(),

        // Limpia el campo al instante y procesa los escaneos en orden (modo rápido).
        buscar() {
            const codigo = this.codigo.trim();
            this.codigo = '';
            if (!codigo) return;
            this.cola = this.cola.then(() => this.procesar(codigo)).catch(() => this.avisar('Error de conexión.', true));
        },

        async procesar(codigo) {
            this.noEncontrado = null; this.opciones = []; this.manual = false;
            const r = await post(@js(route('panel.entrada.buscar')), { codigo });
            if (r.status === 404) {
                this.articulo = null;
                this.noEncontrado = codigo;
                this.avisar(`El código ${codigo} no está registrado.`, true);
                this.codigo = '';
                return this.enfocar();
            }
            if (!r.ok) return this.avisar('No se pudo buscar el código.', true);
            const datos = await r.json();
            if (datos.resultados) {
                this.articulo = null; this.opciones = datos.resultados; this.mensaje = '';
                return;
            }
            this.preparar(datos.articulo);
        },

        // Elegido de la lista de coincidencias por nombre.
        elegir(articulo) { this.opciones = []; this.manual = true; this.preparar(articulo); },

        preparar(articulo) {
            if (!articulo.activo) this.avisar(`${articulo.nombre} está desactivado; la entrada se registrará de todos modos.`, true);
            else this.mensaje = '';
            this.articulo = articulo;
            this.cantidad = 1;
            this.costo = articulo.costo || null;
            this.codigo = '';
            if (this.rapido) return this.registrar();
            this.$nextTick(() => { this.$refs.cantidad.focus(); this.$refs.cantidad.select(); });
        },

        async registrar() {
            if (this.enviando) return;
            this.enviando = true;
            try {
                const r = await post(@js(route('panel.entrada.store')), {
                    articulo_id: this.articulo.id,
                    cantidad: this.rapido ? 1 : this.cantidad,
                    costo_unitario: this.rapido ? null : this.costo,
                    manual: this.manual,
                });
                const datos = await r.json();
                if (!r.ok) return this.avisar(datos.message || 'No se pudo registrar.', true);
                this.recientes.unshift(datos.movimiento);
                this.avisar(`+${datos.movimiento.cantidad} ${datos.articulo.nombre} (${datos.articulo.um}). Stock ahora: ${datos.articulo.stock}`);
                this.articulo = null;
            } finally {
                this.enviando = false;
                this.enfocar();
            }
        },
    };
}
</script>
@endsection
