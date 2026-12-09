@extends('layouts.tienda')
@section('titulo', 'Carrito')

@section('contenido')
<h1 class="mb-4 text-2xl font-bold">Tu carrito</h1>

@if ($renglones->isEmpty())
    <div class="rounded-xl bg-white p-8 text-center shadow-sm">
        <div class="text-5xl">🛒</div>
        <p class="mt-2 text-stone-500">Tu carrito está vacío.</p>
        <a href="{{ route('tienda.inicio') }}" class="mt-4 inline-block rounded-lg bg-[var(--primario)] px-5 py-2 text-white">Ver dulces</a>
    </div>
@else
@php
    $datos = $renglones->map(fn ($r) => [
        'id' => $r->articulo->id,
        'nombre' => $r->articulo->producto->nombre,
        'um' => $r->articulo->unidadMedida->nombre,
        'contenido' => $r->articulo->contenidoTexto(),
        'piezas_por' => $r->articulo->cantidad_contenida ? (float) $r->articulo->cantidad_contenida : null,
        'cantidad' => +$r->cantidad,
        'normal' => (float) $r->articulo->precio,
        'vigente' => $r->articulo->precioVigente(),
        'promo' => $r->promo ? ($r->promo->etiqueta ?: 'Oferta') : null,
        'mayoreo' => $r->articulo->mayoreoJson(),
        'paquetes' => $r->articulo->paquetesJson(),
        'disponible' => max(0, $r->articulo->stock_disponible),
    ])->values();
@endphp
<div class="grid gap-6 lg:grid-cols-3" x-data="carrito(@js($datos))">
    <div class="overflow-hidden rounded-xl bg-white shadow-sm lg:col-span-2">
        <table class="w-full text-sm">
            <thead class="bg-stone-50 text-left text-stone-500">
                <tr class="[&>th]:px-4 [&>th]:py-2"><th>Producto</th><th class="text-right">Precio</th><th class="w-36 text-center">Cantidad</th><th class="text-right">Importe</th><th></th></tr>
            </thead>
            <tbody class="divide-y divide-stone-100">
                <template x-for="r in renglones" :key="r.id">
                    <tr class="[&>td]:px-4 [&>td]:py-3" :class="r.cantidad > r.disponible && 'bg-red-50'">
                        <td>
                            <div class="font-medium" x-text="r.nombre"></div>
                            <div class="text-xs text-stone-500"><span x-text="r.um"></span><template x-if="r.contenido"><span x-text="` · contiene ${r.contenido} (${dinero(pu(r) / r.piezas_por)} c/u)`"></span></template></div>
                            <div x-show="r.contenido && r.cantidad > 1" class="text-xs text-stone-400" x-text="r.contenido ? `Total: ${r.cantidad * r.piezas_por} ${r.contenido.split(' ').slice(1).join(' ')}` : ''"></div>
                            <div x-show="r.cantidad > r.disponible" class="text-xs text-red-600" x-text="`Solo hay ${r.disponible} disponibles`"></div>
                            <div x-show="siguiente(r)" class="text-xs text-green-700" x-text="siguiente(r)"></div>
                        </td>
                        <td class="text-right">
                            <span x-text="dinero(pu(r))"></span>
                            <div x-show="pu(r) < r.normal" class="text-xs text-stone-400 line-through" x-text="dinero(r.normal)"></div>
                            <div x-show="esMayoreo(r)" class="text-xs text-green-700">precio de mayoreo</div>
                            <div x-show="hayOferta(r)" class="text-xs font-medium text-green-700" x-text="ofertaTexto(r)"></div>
                            <div x-show="!esMayoreo(r) && r.promo" class="text-xs text-red-600" x-text="r.promo"></div>
                        </td>
                        <td>
                            <div class="flex items-center justify-center gap-1">
                                <button type="button" class="h-8 w-8 rounded border hover:bg-stone-50" @click="cambiar(r, r.cantidad - 1)" aria-label="Menos">−</button>
                                <input type="number" min="1" step="1" :value="r.cantidad" @input="cambiar(r, $event.target.value)" class="!mt-0 !w-14 !px-1 text-center">
                                <button type="button" class="h-8 w-8 rounded border hover:bg-stone-50" @click="cambiar(r, r.cantidad + 1)" aria-label="Más">+</button>
                            </div>
                        </td>
                        <td class="text-right font-medium" x-text="dinero(linea(r))"></td>
                        <td class="text-right">
                            <form method="POST" :action="@js(url('carrito')) + '/' + r.id">
                                @csrf @method('DELETE')
                                <button class="text-red-600" title="Quitar">✕</button>
                            </form>
                        </td>
                    </tr>
                </template>
            </tbody>
        </table>
        <div class="border-t px-4 py-2 text-right text-xs text-stone-500" x-text="estado"></div>
    </div>

    <div class="h-fit space-y-4 rounded-xl bg-white p-5 shadow-sm">
        <div class="flex items-baseline justify-between">
            <span class="text-stone-500">Total</span>
            <span class="text-3xl font-bold" x-text="dinero(total)">${{ number_format($total, 2) }}</span>
        </div>
        <div x-show="ahorro > 0" class="text-right text-sm text-green-700" x-text="`Ahorras ${dinero(ahorro)}`"></div>
        <div class="rounded-lg bg-amber-50 p-3 text-sm text-amber-900">
            Pagas al recoger en la tienda. Al confirmar, apartamos tus dulces por <b>24 horas</b>; si no pasas por ellos, el pedido se cancela solo y puedes reactivarlo si todavía hay existencias.
        </div>
        @auth('cliente')
            <form method="POST" action="{{ route('tienda.carrito.confirmar') }}" class="space-y-3" @submit="if (guardando) { $event.preventDefault(); }">
                @csrf
                <label class="block text-sm">Notas para la tienda (opcional)
                    <textarea name="notas" rows="2" placeholder="Ej. paso a las 6 pm"></textarea>
                </label>
                <button class="w-full rounded-lg bg-[var(--primario)] py-3 font-medium text-white hover:opacity-90"
                        :disabled="faltan || guardando">Confirmar pedido</button>
                <p x-show="faltan" class="text-xs text-red-600">Ajusta las cantidades marcadas en rojo para continuar.</p>
            </form>
        @else
            <a href="{{ route('tienda.login') }}" class="block w-full rounded-lg bg-[var(--primario)] py-3 text-center font-medium text-white">Entra para confirmar tu pedido</a>
            <p class="text-center text-sm">¿No tienes cuenta? <a href="{{ route('tienda.registro') }}" class="text-[var(--primario)] underline">Crea una</a></p>
        @endauth
    </div>
</div>

<script>
function carrito(renglones) {
    const token = document.querySelector('meta[name=csrf-token]').content;
    const fmt = new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' });
    let espera = null;
    return {
        renglones, guardando: false, estado: 'Los cambios se guardan solos.',
        dinero(n) { return fmt.format(n || 0); },
        // Precio por unidad: el menor entre la oferta vigente y el escalón de mayoreo alcanzado.
        escalon(r) { let e = null; for (const [desde, precio] of r.mayoreo) if (r.cantidad >= desde) e = precio; return e; },
        pu(r) { const e = this.escalon(r); return e !== null ? Math.min(r.vigente, e) : r.vigente; },
        esMayoreo(r) { const e = this.escalon(r); return e !== null && e < r.vigente; },
        // Total del renglón con ofertas «N por $X» (por cada grupo completo de N se cobra el paquete; el resto a precio unitario).
        linea(r) {
            const q = Number(r.cantidad) || 0, u = this.pu(r); let t = u * q;
            for (const [n, p] of (r.paquetes || [])) if (q >= n) { const k = Math.floor(q / n + 1e-9); t = Math.min(t, k * p + (q - k * n) * u); }
            return Math.round(t * 100) / 100;
        },
        hayOferta(r) { return this.linea(r) < Math.round(this.pu(r) * r.cantidad * 100) / 100 - 0.001; },
        ofertaTexto(r) { const o = (r.paquetes || []).filter(([n]) => r.cantidad >= n).sort((a, b) => b[0] - a[0])[0]; return o ? `Oferta ${o[0]} por $${o[1]}` : 'Oferta'; },
        siguiente(r) {
            const p = (r.paquetes || []).find(([n]) => r.cantidad < n);
            if (p) return `Lleva ${p[0] - r.cantidad} más y paga ${p[0]} por ${this.dinero(p[1])}`;
            const s = r.mayoreo.find(([desde, precio]) => r.cantidad < desde && precio < r.vigente);
            return s ? `Lleva ${s[0] - r.cantidad} más y paga ${this.dinero(s[1])} c/u` : '';
        },
        get total() { return Math.round(this.renglones.reduce((t, r) => t + this.linea(r), 0) * 100) / 100; },
        get ahorro() { return Math.round((this.renglones.reduce((t, r) => t + r.normal * r.cantidad, 0) - this.total) * 100) / 100; },
        get faltan() { return this.renglones.some(r => r.cantidad > r.disponible); },
        cambiar(r, valor) {
            const n = Math.max(1, Math.floor(Number(valor) || 1));
            r.cantidad = n;
            this.guardando = true; this.estado = 'Guardando…';
            clearTimeout(espera);
            espera = setTimeout(() => this.guardar(), 400);
        },
        async guardar() {
            const cantidades = Object.fromEntries(this.renglones.map(r => [r.id, r.cantidad]));
            try {
                const res = await fetch(@js(route('tienda.carrito.actualizar')), {
                    method: 'PUT',
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token },
                    body: JSON.stringify({ cantidades }),
                });
                if (!res.ok) throw 0;
                const d = await res.json();
                document.querySelectorAll('[data-carrito-piezas]').forEach(e => e.textContent = d.piezas);
                this.estado = 'Guardado ✓';
            } catch (e) {
                this.estado = 'No se pudo guardar; revisa tu conexión.';
            } finally {
                this.guardando = false;
            }
        },
    };
}
</script>
@endif
@endsection
