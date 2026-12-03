@extends('layouts.panel')
@section('titulo', 'Etiquetas con código de barras')

@section('contenido')
<div x-data="etiquetas(@js($preseleccion))" x-init="$refs.q.focus()" class="mx-auto max-w-4xl space-y-4">
    <div class="relative rounded-xl bg-white p-5 shadow-sm">
        <label class="block text-sm font-medium">Escanea o escribe el nombre del producto
            <input x-ref="q" x-model="q" @keydown.enter.prevent="buscar()" autocomplete="off"
                   class="w-full rounded-lg border-2 border-pink-400 px-4 py-3 font-mono text-xl" placeholder="Agregar a la lista…">
        </label>
        <p x-show="aviso" x-text="aviso" class="mt-2 text-sm text-red-600"></p>
        <ul x-show="opciones.length" x-cloak class="mt-2 divide-y rounded-lg border">
            <template x-for="o in opciones" :key="o.id">
                <li @click="agregar(o)" class="flex cursor-pointer justify-between px-4 py-2 hover:bg-pink-50">
                    <span><b x-text="o.nombre"></b> <span class="text-stone-500" x-text="o.um"></span></span>
                    <span class="font-mono text-xs text-stone-500" x-text="o.codigo"></span>
                </li>
            </template>
        </ul>
    </div>

    <form method="POST" action="{{ route('panel.etiquetas.imprimir') }}" target="_blank" class="space-y-4 rounded-xl bg-white p-5 shadow-sm">
        @csrf
        <table class="w-full text-sm">
            <thead class="text-left text-stone-500"><tr class="[&>th]:py-1"><th>Producto</th><th>Código</th><th class="text-right">Precio</th><th class="w-28 text-center">Etiquetas</th><th></th></tr></thead>
            <tbody class="divide-y divide-stone-100">
                <template x-for="(r, i) in lista" :key="r.id">
                    <tr class="[&>td]:py-2">
                        <td><b x-text="r.nombre"></b> <span class="text-stone-500" x-text="r.um"></span></td>
                        <td class="font-mono text-xs" x-text="r.codigo"></td>
                        <td class="text-right" x-text="'$' + r.precio.toFixed(2)"></td>
                        <td><input type="number" min="0" max="500" :name="`copias[${r.id}]`" x-model.number="r.copias" class="!mt-0 text-center"></td>
                        <td class="text-right"><button type="button" class="text-red-600" @click="lista.splice(i, 1)">✕</button></td>
                    </tr>
                </template>
                <tr x-show="!lista.length"><td colspan="5" class="py-8 text-center text-stone-400">Escanea productos para armar la lista de etiquetas</td></tr>
            </tbody>
        </table>

        <div class="grid gap-4 border-t pt-4 sm:grid-cols-2">
            <fieldset class="space-y-2 text-sm">
                <legend class="mb-1 font-medium">Formato</legend>
                @foreach ($formatos as $k => $t)
                    <label class="flex items-center gap-2"><input type="radio" name="formato" value="{{ $k }}" @checked($loop->first) class="accent-pink-600"> {{ $t }}</label>
                @endforeach
            </fieldset>
            <div class="space-y-3 text-sm">
                <label class="flex items-center gap-2"><input type="hidden" name="precio" value="0"><input type="checkbox" name="precio" value="1" checked> Mostrar precio en la etiqueta</label>
                <div class="text-stone-500">Total: <b x-text="total"></b> etiqueta(s)</div>
                <button class="rounded-lg bg-pink-600 px-5 py-2.5 font-medium text-white hover:bg-pink-700" :disabled="!total">🖨 Vista para imprimir</button>
            </div>
        </div>
    </form>
</div>

<script>
function etiquetas(pre) {
    return {
        q: '', opciones: [], aviso: '', lista: pre,
        get total() { return this.lista.reduce((s, r) => s + (Number(r.copias) || 0), 0); },
        async buscar() {
            const q = this.q.trim(); this.q = '';
            if (!q) return;
            this.aviso = ''; this.opciones = [];
            const r = await fetch(@js(route('panel.etiquetas.buscar')) + '?q=' + encodeURIComponent(q), { headers: { Accept: 'application/json' } });
            const d = await r.json();
            if (d.exacto || d.resultados.length === 1) return this.agregar(d.resultados[0]);
            if (!d.resultados.length) { this.aviso = `No se encontró "${q}".`; return; }
            this.opciones = d.resultados;
        },
        agregar(o) {
            const r = this.lista.find(x => x.id === o.id);
            r ? r.copias++ : this.lista.push({ ...o, copias: 1 });
            this.opciones = [];
            this.$refs.q.focus();
        },
    };
}
</script>
@endsection
