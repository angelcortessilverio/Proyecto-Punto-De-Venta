{{--
    Contenido que se vuelve a cargar solo cuando llega un aviso del tipo indicado
    (por sockets o por la consulta periódica), sin recargar toda la página.
    <x-refrescable id="lista-pedidos" tipos="pedidos"> … </x-refrescable>
--}}
@props(['id', 'tipos'])
<div id="{{ $id }}" x-data="{ espera: null }"
     @panel-aviso.window="if (@js(explode(',', $tipos)).includes($event.detail.tipo)) {
         clearTimeout(espera);
         espera = setTimeout(async () => {
             const r = await fetch(location.href, { headers: { 'X-Sondeo': '1' } });
             if (!r.ok) return;
             const nuevo = new DOMParser().parseFromString(await r.text(), 'text/html').getElementById(@js($id));
             if (nuevo) { $el.innerHTML = nuevo.innerHTML; $el.classList.add('ring-2', 'ring-amber-300'); setTimeout(() => $el.classList.remove('ring-2', 'ring-amber-300'), 1200); }
         }, 400);
     }" {{ $attributes->merge(['class' => 'rounded-xl transition']) }}>
    {{ $slot }}
</div>
