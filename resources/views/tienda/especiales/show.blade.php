@extends('layouts.tienda')
@section('titulo', 'Pedido especial '.$p->folio)

@php $dinero = fn ($n) => '$'.number_format((float) $n, 2); @endphp

@section('contenido')
<a href="{{ route('tienda.pedidos') }}" class="text-sm text-[var(--primario)] underline">← Mis pedidos</a>

<div class="mt-3 grid gap-6 lg:grid-cols-3">
    <div class="space-y-4 lg:col-span-2">
        <div class="rounded-xl bg-white p-5 shadow-sm">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h1 class="text-2xl font-bold">🎁 Pedido especial {{ $p->folio }}</h1>
                <x-estado-especial :p="$p" class="text-sm" />
            </div>
            <div class="mt-3 flex gap-4">
                @if ($p->modelo?->imagen)<img src="{{ asset('uploads/'.$p->modelo->imagen) }}" class="h-24 w-24 rounded-lg object-cover" alt="">@endif
                <dl class="space-y-1 text-sm">
                    <div><dt class="inline font-medium">Pediste:</dt> <dd class="inline">{{ $p->descripcion }}</dd></div>
                    <div><dt class="inline font-medium">Cantidad:</dt> <dd class="inline">{{ $p->cantidad }}</dd></div>
                    <div><dt class="inline font-medium">Para el:</dt> <dd class="inline">{{ $p->fecha_entrega->translatedFormat('l d \d\e F, H:i') }}</dd></div>
                    @if ($p->dedicatoria)<div><dt class="inline font-medium">Dedicatoria:</dt> <dd class="inline">“{{ $p->dedicatoria }}”</dd></div>@endif
                    @if ($p->imagen_referencia)<div class="pt-1"><dt class="font-medium">Tu foto de referencia:</dt><dd><img src="{{ asset('uploads/'.$p->imagen_referencia) }}" class="mt-1 h-32 cursor-zoom-in rounded-lg object-cover" x-data @click="$dispatch('ver-imagen', { src: $el.src, titulo: 'Tu foto de referencia' })" alt=""></dd></div>@endif
                </dl>
            </div>
        </div>

        @switch($p->estado)
            @case('solicitado')
                <div class="rounded-xl bg-amber-50 p-5 text-amber-900">Recibimos tu solicitud. En cuanto la revisemos te mandamos la cotización aquí. Si tienes dudas, escríbenos por el chat. 💬</div>
                @break
            @case('cotizado')
                <div class="rounded-xl border-2 border-[var(--primario)] bg-white p-5 shadow-sm">
                    <h2 class="text-lg font-semibold">Tu cotización</h2>
                    <div class="mt-2 grid grid-cols-2 gap-3 text-center">
                        <div class="rounded-lg bg-stone-50 p-3"><div class="text-sm text-stone-500">Total</div><div class="text-2xl font-bold">{{ $dinero($p->precio_total) }}</div></div>
                        <div class="rounded-lg bg-stone-50 p-3"><div class="text-sm text-stone-500">Anticipo para empezar</div><div class="text-2xl font-bold">{{ $dinero($p->anticipo_requerido) }}</div></div>
                    </div>
                    @if ($p->notas_tienda)<p class="mt-3 whitespace-pre-line text-sm text-stone-700">📝 {{ $p->notas_tienda }}</p>@endif
                    <p class="mt-2 text-sm">Entrega: <b>{{ $p->fecha_entrega->translatedFormat('l d \d\e F, H:i') }}</b></p>
                    <div class="mt-4 flex flex-wrap gap-2">
                        <form method="POST" action="{{ route('tienda.especiales.responder', $p) }}">@csrf<input type="hidden" name="acepta" value="1">
                            <button class="rounded-lg bg-[var(--primario)] px-6 py-2.5 font-medium text-white">Aceptar cotización</button></form>
                        <form method="POST" action="{{ route('tienda.especiales.responder', $p) }}" onsubmit="return confirm('¿Rechazar la cotización?')">@csrf<input type="hidden" name="acepta" value="0">
                            <button class="rounded-lg border px-6 py-2.5">No, gracias</button></form>
                    </div>
                </div>
                @break
            @case('aceptado')
                <div class="rounded-xl bg-violet-50 p-5 text-violet-900">Aceptaste la cotización. <b>Pasa a la tienda a dejar tu anticipo de {{ $dinero($p->falta_anticipo) }}</b> para empezar a prepararlo; te daremos tu ticket.</div>
                @break
            @case('en_preparacion')
                <div class="rounded-xl bg-blue-50 p-5 text-blue-900">¡Estamos preparando tu pedido! Lo tendremos listo para el {{ $p->fecha_entrega->translatedFormat('d \d\e F, H:i') }}.</div>
                @break
            @case('listo')
                <div class="rounded-xl bg-green-50 p-5 text-green-900">¡Tu pedido está listo! Pasa por él{{ $p->saldo > 0 ? ' y liquida el saldo de '.$dinero($p->saldo) : '' }}.</div>
                @break
            @case('entregado')
                <div class="rounded-xl bg-stone-100 p-5 text-stone-700">Entregado. ¡Gracias por tu compra!</div>
                @break
            @default
                <div class="rounded-xl bg-stone-100 p-5 text-stone-700">Este pedido está {{ strtolower($p->etiqueta_estado[0]) }}.{{ $p->notas_tienda ? ' '.$p->notas_tienda : '' }}</div>
        @endswitch

        <button type="button" x-data @click="$dispatch('abrir-chat', @js('Hola, tengo una duda sobre mi pedido especial '.$p->folio.': '))"
                class="rounded-lg border border-stone-300 bg-white px-5 py-2.5 hover:bg-stone-50">💬 Preguntar por este pedido</button>
    </div>

    <aside class="h-fit rounded-xl bg-white p-5 shadow-sm">
        <h2 class="font-semibold">Pagos</h2>
        <dl class="mt-2 space-y-1 text-sm">
            <div class="flex justify-between"><dt>Total</dt><dd>{{ $p->precio_total ? $dinero($p->precio_total) : 'por cotizar' }}</dd></div>
            <div class="flex justify-between"><dt>Pagado</dt><dd class="text-green-700">{{ $dinero($p->pagado) }}</dd></div>
            <div class="flex justify-between border-t pt-1 font-semibold"><dt>Saldo</dt><dd>{{ $dinero($p->saldo) }}</dd></div>
        </dl>
        <ul class="mt-3 space-y-1 text-xs text-stone-500">
            @foreach ($p->pagos as $pg)
                <li>{{ $pg->fecha->format('d/m H:i') }} · {{ \App\Models\PagoEspecial::TIPOS[$pg->tipo] }} {{ $dinero($pg->monto) }} ({{ $pg->folio }})</li>
            @endforeach
        </ul>
    </aside>
</div>
@endsection
