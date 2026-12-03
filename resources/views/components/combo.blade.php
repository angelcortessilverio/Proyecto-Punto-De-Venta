{{--
    Select con buscador y alta rápida.
    <x-combo name="categoria_id" :opciones="[['id' => 1, 'texto' => 'Dulces'], …]" :valor="3"
             :crear="route('panel.opciones.categoria')" placeholder="Busca o crea una categoría…" />
--}}
@props(['name', 'opciones', 'valor' => null, 'crear' => null, 'placeholder' => 'Escribe para buscar…', 'vacio' => '— Ninguna —', 'extra' => []])
<div x-data="combo(@js(collect($opciones)->values()), @js($valor ? (int) $valor : null), @js($crear), @js($extra))" class="relative" @click.outside="abierto = false">
    <input type="hidden" name="{{ $name }}" :value="valor ?? ''">
    <div class="flex gap-1">
        <input x-model="q" @focus="abierto = true; $nextTick(() => $el.select())" @input="abierto = true; marcado = 0"
               @keydown.down.prevent="marcado = Math.min(marcado + 1, total() - 1)" @keydown.up.prevent="marcado = Math.max(marcado - 1, 0)"
               @keydown.enter.prevent="elegirMarcado()" @keydown.escape="abierto = false; q = textoActual()"
               :placeholder="@js($placeholder)" autocomplete="off" class="!mt-1">
        <button type="button" x-show="valor" @click="elegir(null)" class="mt-1 rounded-lg border px-2 text-stone-400 hover:text-red-600" title="Quitar">×</button>
    </div>
    <ul x-show="abierto" x-cloak class="absolute inset-x-0 z-30 mt-1 max-h-64 overflow-y-auto rounded-lg border bg-white text-sm shadow-lg">
        <li @click="elegir(null)" class="cursor-pointer px-3 py-1.5 text-stone-400 hover:bg-stone-50">{{ $vacio }}</li>
        <template x-for="(o, i) in filtradas()" :key="o.id">
            <li @click="elegir(o)" @mouseenter="marcado = i" :class="i === marcado && 'bg-pink-50'" class="cursor-pointer px-3 py-1.5" x-text="o.texto"></li>
        </template>
        <li x-show="crear && q.trim() && !exacta()" @click="crearNueva()" @mouseenter="marcado = filtradas().length"
            :class="marcado === filtradas().length && 'bg-pink-50'" class="cursor-pointer border-t px-3 py-2 font-medium text-pink-700">
            + Crear “<span x-text="q.trim()"></span>”<span x-show="creando"> …</span>
        </li>
        <li x-show="!filtradas().length && !(crear && q.trim())" class="px-3 py-1.5 text-stone-400">Sin resultados</li>
    </ul>
    <p x-show="error" x-text="error" class="mt-1 text-xs text-red-600"></p>
</div>

@once
<script>
function combo(opciones, valor, urlCrear, extra) {
    const token = document.querySelector('meta[name=csrf-token]').content;
    const norm = s => (s || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');
    return {
        opciones, valor, crear: urlCrear, abierto: false, marcado: 0, creando: false, error: '',
        q: '',
        init() { this.q = this.textoActual(); },
        textoActual() { return this.opciones.find(o => o.id === this.valor)?.texto ?? ''; },
        filtradas() {
            const t = norm(this.q.trim());
            if (!t || t === norm(this.textoActual())) return this.opciones;
            return this.opciones.filter(o => norm(o.texto).includes(t));
        },
        exacta() { const t = norm(this.q.trim()); return this.opciones.some(o => norm(o.texto.split(' › ').pop()) === t || norm(o.texto) === t); },
        total() { return this.filtradas().length + (this.crear && this.q.trim() && !this.exacta() ? 1 : 0); },
        elegir(o) { this.valor = o ? o.id : null; this.q = o ? o.texto : ''; this.abierto = false; this.error = ''; },
        elegirMarcado() {
            const f = this.filtradas();
            if (this.marcado < f.length) return this.elegir(f[this.marcado]);
            if (this.crear && this.q.trim()) this.crearNueva();
        },
        async crearNueva() {
            if (this.creando) return;
            this.creando = true; this.error = '';
            try {
                const r = await fetch(this.crear, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token },
                    body: JSON.stringify({ nombre: this.q.trim(), ...extra }),
                });
                const d = await r.json();
                if (!r.ok) throw new Error(d.message || 'No se pudo crear.');
                if (!this.opciones.some(o => o.id === d.id)) this.opciones.push({ id: d.id, texto: d.texto });
                this.elegir({ id: d.id, texto: d.texto });
            } catch (e) {
                this.error = e.message;
            } finally {
                this.creando = false;
            }
        },
    };
}
</script>
@endonce
