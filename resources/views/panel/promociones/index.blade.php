@extends('layouts.panel')
@section('titulo', 'Promociones')

@php $dinero = fn ($n) => '$'.number_format((float) $n, 2); @endphp

@section('contenido')
<div class="grid gap-6 lg:grid-cols-5">
    <form method="POST" action="{{ route('panel.promociones.store') }}" class="space-y-4 rounded-xl bg-white p-5 shadow-sm lg:col-span-2"
          x-data="buscadorArticulos(@js($elegidos), @js(old('tipo', 'porcentaje')))">
        @csrf
        <h2 class="font-semibold">Nueva promoción</h2>
        <p class="text-xs text-stone-500">Es distinta al mayoreo: es un descuento temporal para cualquier cantidad. Si un artículo tiene ambos, se cobra el precio más bajo.</p>

        <div>
            <div class="text-sm font-medium">Artículos <span class="text-stone-500" x-text="`(${sel.length} elegidos)`"></span></div>

            {{-- Elegidos --}}
            <div class="mt-1 flex flex-wrap gap-1.5" x-show="sel.length">
                <template x-for="(a, i) in sel" :key="a.id">
                    <span class="flex items-center gap-1 rounded-full bg-pink-50 py-1 pl-3 pr-1 text-sm text-pink-900 ring-1 ring-pink-200">
                        <span><span x-text="`${a.nombre} · ${a.um} · `"></span><span :class="nuevo(a) !== null && 'line-through text-pink-400'" x-text="'$' + a.precio.toFixed(2)"></span><template x-if="nuevo(a) !== null"><b :class="nuevo(a) >= a.precio ? 'text-red-600' : 'text-green-700'" x-text="' → $' + nuevo(a).toFixed(2) + (nuevo(a) >= a.precio ? ' (no es descuento)' : '')"></b></template></span>
                        <input type="hidden" name="articulos[]" :value="a.id">
                        <button type="button" @click="sel.splice(i, 1)" class="h-5 w-5 rounded-full leading-none hover:bg-pink-200" aria-label="Quitar">×</button>
                    </span>
                </template>
            </div>

            {{-- Buscador con sugerencias --}}
            <div class="relative" @click.outside="abierto = false">
                <input x-model="q" @input.debounce.250ms="buscar()" @focus="abierto = opciones.length > 0"
                       @keydown.down.prevent="marcado = Math.min(marcado + 1, opciones.length - 1)"
                       @keydown.up.prevent="marcado = Math.max(marcado - 1, 0)"
                       @keydown.enter.prevent="opciones[marcado] && elegir(opciones[marcado])"
                       @keydown.escape="abierto = false"
                       placeholder="Escribe el nombre o escanea el código…" autocomplete="off" class="text-sm">
                <ul x-show="abierto" x-cloak class="absolute inset-x-0 z-20 mt-1 max-h-64 overflow-y-auto rounded-lg border bg-white shadow-lg">
                    <template x-for="(o, i) in opciones" :key="o.id">
                        <li @click="elegir(o)" @mouseenter="marcado = i"
                            class="flex cursor-pointer items-center justify-between gap-2 px-3 py-2 text-sm"
                            :class="[i === marcado ? 'bg-pink-50' : '', yaElegido(o) ? 'opacity-50' : '']">
                            <span><b x-text="o.nombre"></b> <span class="text-stone-500" x-text="o.um"></span>
                                <span class="block font-mono text-[11px] text-stone-400" x-text="o.codigo"></span></span>
                            <span class="whitespace-nowrap text-stone-600" x-text="yaElegido(o) ? 'elegido' : '$' + o.precio.toFixed(2)"></span>
                        </li>
                    </template>
                    <li x-show="!opciones.length && q.trim().length >= 2" class="px-3 py-2 text-sm text-stone-500">Sin resultados.</li>
                </ul>
            </div>
            <p class="mt-1 text-xs text-stone-500">Elige con clic o con ↑ ↓ y Enter. Puedes agregar varios.</p>
        </div>

        <div class="grid grid-cols-2 gap-2 text-sm">
            <button type="button" @click="tipo = 'porcentaje'" :class="tipo === 'porcentaje' ? 'border-pink-600 bg-pink-50 text-pink-800' : 'border-stone-200'" class="rounded-lg border-2 py-2 font-medium">% de descuento</button>
            <button type="button" @click="tipo = 'precio'" :class="tipo === 'precio' ? 'border-pink-600 bg-pink-50 text-pink-800' : 'border-stone-200'" class="rounded-lg border-2 py-2 font-medium">Precio especial</button>
            <input type="hidden" name="tipo" :value="tipo">
        </div>
        <label class="block text-sm"><span x-text="tipo === 'porcentaje' ? 'Descuento (%)' : 'Precio especial por unidad ($)'"></span>
            <input name="valor" type="number" step="0.01" min="0" required x-model.number="valor" class="text-xl">
        </label>
        <label class="block text-sm">Etiqueta que verá el cliente (opcional)
            <input name="etiqueta" maxlength="60" value="{{ old('etiqueta') }}" placeholder="Ej. Buen Fin, Día del niño, Remate">
        </label>
        <div class="grid grid-cols-2 gap-3">
            <label class="block text-sm">Empieza<input type="datetime-local" name="inicia" required value="{{ old('inicia', now()->format('Y-m-d\TH:i')) }}"></label>
            <label class="block text-sm">Termina (opcional)<input type="datetime-local" name="termina" value="{{ old('termina') }}"></label>
        </div>
        <button class="w-full rounded-lg bg-pink-600 py-2.5 font-medium text-white hover:bg-pink-700" :disabled="!sel.length">Crear promoción</button>
    </form>

    <div class="space-y-6 lg:col-span-3">
        @foreach (['Vigentes ahora' => $vigentes, 'Próximas' => $proximas, 'Terminadas' => $terminadas] as $titulo => $lista)
            <section class="overflow-x-auto rounded-xl bg-white shadow-sm" x-data="{ editando: {{ (int) session('editar') }} }">
                <h2 class="px-4 pt-4 font-semibold">{{ $titulo }} <span class="text-stone-400">({{ $lista->count() }})</span></h2>
                <table class="mt-2 w-full text-sm">
                    <tbody class="divide-y divide-stone-100">
                    @forelse ($lista as $p)
                        <tr class="[&>td]:px-4 [&>td]:py-2 {{ $titulo === 'Terminadas' ? 'text-stone-400' : '' }}">
                            <td><b>{{ $p->articulo->producto->nombre }}</b> <span class="text-stone-500">{{ $p->articulo->unidadMedida->nombre }}</span>
                                @if ($p->etiqueta)<div class="text-xs text-pink-700">{{ $p->etiqueta }}</div>@endif</td>
                            <td class="whitespace-nowrap">{{ $p->descripcion }}</td>
                            <td class="whitespace-nowrap"><span class="line-through">{{ $dinero($p->articulo->precio) }}</span> → <b>{{ $dinero($p->aplicar((float) $p->articulo->precio)) }}</b></td>
                            <td class="whitespace-nowrap text-xs">{{ $p->inicia->format('d/m/y H:i') }}<br>{{ $p->termina ? 'a '.$p->termina->format('d/m/y H:i') : 'sin fecha de fin' }}</td>
                            <td class="whitespace-nowrap text-right">
                                @if ($titulo !== 'Terminadas')
                                    <button type="button" @click="editando = editando === {{ $p->id }} ? 0 : {{ $p->id }}" class="mr-3 text-pink-700 hover:underline">Editar</button>
                                    <form method="POST" action="{{ route('panel.promociones.terminar', $p) }}" class="inline" onsubmit="return confirm('¿Terminar esta promoción ahora?')">
                                        @csrf <button class="text-red-600 hover:underline">Terminar</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                        @if ($titulo !== 'Terminadas')
                        <tr x-show="editando === {{ $p->id }}" x-cloak>
                            <td colspan="5" class="bg-stone-50 px-4 py-3">
                                <form method="POST" action="{{ route('panel.promociones.update', $p) }}" class="grid items-end gap-3 text-sm sm:grid-cols-6"
                                      x-data="{ tipo: @js($p->tipo), valor: {{ (float) $p->valor }}, precio: {{ (float) $p->articulo->precio }} }">
                                    @csrf @method('PUT')
                                    <input type="hidden" name="tipo" :value="tipo">
                                    <div class="sm:col-span-2">Tipo
                                        <div class="mt-1 grid grid-cols-2 gap-1">
                                            <button type="button" @click="tipo = 'porcentaje'" :class="tipo === 'porcentaje' ? 'border-pink-600 bg-pink-50' : 'bg-white'" class="rounded-lg border-2 py-1.5">%</button>
                                            <button type="button" @click="tipo = 'precio'" :class="tipo === 'precio' ? 'border-pink-600 bg-pink-50' : 'bg-white'" class="rounded-lg border-2 py-1.5">Precio</button>
                                        </div>
                                    </div>
                                    <label><span x-text="tipo === 'porcentaje' ? 'Descuento %' : 'Precio $'"></span>
                                        <input name="valor" type="number" step="0.01" min="0" required x-model.number="valor"></label>
                                    <label class="sm:col-span-3">Etiqueta<input name="etiqueta" maxlength="60" value="{{ $p->etiqueta }}"></label>
                                    <label class="sm:col-span-2">Empieza<input type="datetime-local" name="inicia" required value="{{ $p->inicia->format('Y-m-d\TH:i') }}"></label>
                                    <label class="sm:col-span-2">Termina<input type="datetime-local" name="termina" value="{{ $p->termina?->format('Y-m-d\TH:i') }}"></label>
                                    <div class="sm:col-span-2">
                                        <div class="text-xs text-stone-500">Quedaría:
                                            <b x-text="'$' + (Math.round((tipo === 'porcentaje' ? precio * (1 - valor / 100) : valor) * 100) / 100).toFixed(2)"></b>
                                            <span class="line-through">{{ $dinero($p->articulo->precio) }}</span></div>
                                        <div class="mt-1 flex gap-2">
                                            <button class="rounded-lg bg-pink-600 px-3 py-1.5 text-white">Guardar</button>
                                            <button type="button" @click="editando = 0" class="rounded-lg border bg-white px-3 py-1.5">Cancelar</button>
                                        </div>
                                    </div>
                                </form>
                            </td>
                        </tr>
                        @endif
                    @empty
                        <tr><td class="px-4 py-4 text-stone-500">Ninguna.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </section>
        @endforeach
    </div>
</div>
<script>
function buscadorArticulos(elegidos, tipo) {
    return {
        tipo, sel: elegidos, valor: @js(old('valor') !== null ? (float) old('valor') : null), q: '', opciones: [], abierto: false, marcado: 0,
        // Precio que quedaría con la promoción, para referencia (null si aún no hay valor).
        nuevo(a) {
            const v = Number(this.valor);
            if (!v) return null;
            return Math.round((this.tipo === 'porcentaje' ? a.precio * (1 - Math.min(v, 100) / 100) : v) * 100) / 100;
        },
        yaElegido(o) { return this.sel.some(a => a.id === o.id); },
        async buscar() {
            const q = this.q.trim();
            if (q.length < 2) { this.opciones = []; this.abierto = false; return; }
            const r = await fetch(@js(route('panel.etiquetas.buscar')) + '?q=' + encodeURIComponent(q), { headers: { Accept: 'application/json' } });
            const d = await r.json();
            if (q !== this.q.trim()) return; // llegó una búsqueda más nueva
            this.opciones = d.resultados; this.marcado = 0; this.abierto = true;
            if (d.exacto) this.elegir(d.resultados[0]); // escaneo: se agrega directo
        },
        elegir(o) {
            if (!this.yaElegido(o)) this.sel.push(o);
            this.q = ''; this.opciones = []; this.abierto = false;
        },
    };
}
</script>
@endsection
