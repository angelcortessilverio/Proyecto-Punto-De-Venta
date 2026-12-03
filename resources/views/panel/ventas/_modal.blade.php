{{--
    Ventana emergente para ver una venta. Uso: en cualquier enlace o botón
    @click.prevent="$dispatch('ver-venta', 'URL del detalle')"
--}}
<div x-data="{ abierto: false, cargando: false, html: '' }"
     @ver-venta.window="abierto = true; cargando = true; html = '';
        fetch($event.detail, { headers: { Accept: 'text/html' } })
            .then(r => r.ok ? r.text() : Promise.reject())
            .then(t => html = t)
            .catch(() => html = '<p class=&quot;text-red-600&quot;>No se pudo cargar la venta.</p>')
            .finally(() => cargando = false)"
     @keydown.escape.window="abierto = false"
     x-show="abierto" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4" @click.self="abierto = false">
    <div class="relative max-h-[90vh] w-full max-w-2xl overflow-y-auto rounded-2xl bg-white p-6 shadow-xl">
        <button type="button" @click="abierto = false" class="absolute right-4 top-3 text-2xl leading-none text-stone-400 hover:text-stone-700" aria-label="Cerrar">×</button>
        <div x-show="cargando" class="py-10 text-center text-stone-500">Cargando…</div>
        <div x-show="!cargando" x-html="html"></div>
    </div>
</div>
