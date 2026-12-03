@extends('layouts.panel')
@section('titulo', 'Pedido especial '.$p->folio)

@php
    $dinero = fn ($n) => '$'.number_format((float) $n, 2);
    $cotizable = in_array($p->estado, ['solicitado', 'cotizado', 'rechazado']);
    $cobrable = in_array($p->estado, ['cotizado', 'aceptado', 'en_preparacion', 'listo']) && $p->precio_total && $p->saldo > 0;
    $totalSugerido = (float) ($p->precio_total ?: ((float) ($p->modelo?->precio_base ?? 0) * $p->cantidad));
    $sugerido = in_array($p->estado, ['cotizado', 'aceptado']) && $p->falta_anticipo > 0 ? $p->falta_anticipo : $p->saldo;
@endphp

@section('contenido')
<a href="{{ route('panel.especiales.index') }}" class="text-sm text-pink-700 hover:underline">← Pedidos especiales</a>

@if (session('ticket'))
    <div class="mt-3 flex flex-wrap gap-2"><a href="{{ session('ticket') }}?ver=1" target="_blank" class="rounded-lg border border-stone-300 bg-white px-4 py-2 text-sm">👁 Ver ticket</a><a href="{{ session('ticket') }}" target="_blank" class="rounded-lg bg-stone-800 px-4 py-2 text-sm text-white">🖨 Imprimir ticket</a></div>
@endif

<div class="mt-3 grid gap-6 lg:grid-cols-3">
    <div class="space-y-4 lg:col-span-2">
        {{-- Datos del pedido --}}
        <section class="rounded-xl bg-white p-5 shadow-sm">
            <div class="flex flex-wrap items-start justify-between gap-2">
                <div>
                    <h2 class="text-xl font-semibold">{{ $p->folio }} <x-estado-especial :p="$p" class="ml-1 align-middle" /></h2>
                    <p class="text-sm text-stone-500">{{ $p->nombre_contacto }} · {{ $p->telefono_contacto }}{{ $p->cliente ? ' · '.$p->cliente->correo : ' · (registrado en mostrador)' }}</p>
                    <p class="text-sm text-stone-500">Solicitado el {{ $p->creado_en->format('d/m/Y H:i') }}{{ $p->temporada ? ' · '.$p->temporada->titulo : '' }}</p>
                </div>
                <div class="rounded-lg bg-pink-50 px-4 py-2 text-right">
                    <div class="text-xs text-pink-800">Entrega</div>
                    <div class="font-semibold text-pink-900">{{ $p->fecha_entrega->translatedFormat('l d/m/Y H:i') }}</div>
                    <div class="text-xs text-pink-800">{{ $p->fecha_entrega->diffForHumans() }}</div>
                </div>
            </div>
            <div class="mt-4 flex gap-4">
                @if ($p->modelo?->imagen)<img src="{{ asset('uploads/'.$p->modelo->imagen) }}" class="h-28 w-28 rounded-lg object-cover" alt="">@endif
                <dl class="flex-1 space-y-1 text-sm">
                    <div><dt class="inline font-medium">Pide:</dt> <dd class="inline whitespace-pre-line">{{ $p->descripcion }}</dd></div>
                    <div><dt class="inline font-medium">Cantidad:</dt> <dd class="inline">{{ $p->cantidad }}</dd></div>
                    @if ($p->dedicatoria)<div><dt class="inline font-medium">Dedicatoria:</dt> <dd class="inline">“{{ $p->dedicatoria }}”</dd></div>@endif
                    @if ($p->notas_cliente)<div><dt class="inline font-medium">Notas del cliente:</dt> <dd class="inline">{{ $p->notas_cliente }}</dd></div>@endif
                    @if ($p->imagen_referencia)<div class="pt-1"><dt class="font-medium">Foto de referencia del cliente:</dt><dd><a href="{{ asset('uploads/'.$p->imagen_referencia) }}" target="_blank"><img src="{{ asset('uploads/'.$p->imagen_referencia) }}" class="mt-1 h-40 rounded-lg object-cover shadow hover:opacity-90" alt="Referencia"></a><span class="text-xs text-stone-500">Clic para verla completa</span></dd></div>@endif
                    @if ($p->modelo?->precio_base)<div class="text-stone-500">Precio de referencia del modelo: desde {{ $dinero($p->modelo->precio_base) }}</div>@endif
                </dl>
            </div>
        </section>

        {{-- Cotización --}}
        <section class="rounded-xl bg-white p-5 shadow-sm">
            <h3 class="font-semibold">Cotización</h3>
            @if ($p->precio_total)
                <p class="mt-1 text-sm">Total <b>{{ $dinero($p->precio_total) }}</b> · anticipo requerido <b>{{ $dinero($p->anticipo_requerido) }}</b>
                    · cotizó {{ $p->cotizador?->nombre }} el {{ $p->cotizado_en?->format('d/m H:i') }}</p>
                @if ($p->notas_tienda)<p class="mt-1 whitespace-pre-line text-sm text-stone-600">📝 {{ $p->notas_tienda }}</p>@endif
            @endif
            @if ($cotizable)
                <form method="POST" action="{{ route('panel.especiales.cotizar', $p) }}" class="mt-3 grid items-end gap-3 text-sm sm:grid-cols-4"
                      x-data="{ total: {{ $totalSugerido ?: 'null' }}, anticipo: {{ (float) ($p->anticipo_requerido ?? 0) }} }">
                    @csrf
                    <label>Precio total $<input name="precio_total" type="number" step="0.01" min="0.01" x-model.number="total" required></label>
                    <label>Anticipo requerido $<input name="anticipo_requerido" type="number" step="0.01" min="0" x-model.number="anticipo" required></label>
                    <div class="flex flex-wrap gap-1 pb-2">
                        @foreach ([0, 30, 50, 100] as $pct)
                            <button type="button" class="rounded border px-2 py-1 text-xs hover:bg-stone-50" @click="anticipo = Math.round((total || 0) * {{ $pct / 100 }} * 100) / 100">{{ $pct }}%</button>
                        @endforeach
                    </div>
                    <label>Cambiar fecha de entrega<input type="datetime-local" name="fecha_entrega" value="{{ $p->fecha_entrega->format('Y-m-d\TH:i') }}"></label>
                    <label class="sm:col-span-4">Notas para el cliente (qué incluye, condiciones…)<textarea name="notas_tienda" rows="2">{{ $p->notas_tienda }}</textarea></label>
                    <div class="sm:col-span-4"><button class="rounded-lg bg-pink-600 px-5 py-2 font-medium text-white hover:bg-pink-700">{{ $p->precio_total ? 'Actualizar cotización' : 'Enviar cotización' }}</button></div>
                </form>
            @endif
            @if ($p->estado === 'cotizado')
                <div class="mt-3 flex flex-wrap items-center gap-2 border-t pt-3 text-sm">
                    <span class="text-stone-600">¿El cliente respondió por teléfono o en persona?</span>
                    <form method="POST" action="{{ route('panel.especiales.responder', $p) }}">@csrf<input type="hidden" name="acepta" value="1">
                        <button class="rounded-lg border border-green-300 px-3 py-1.5 text-green-800 hover:bg-green-50">Aceptó</button></form>
                    <form method="POST" action="{{ route('panel.especiales.responder', $p) }}">@csrf<input type="hidden" name="acepta" value="0">
                        <button class="rounded-lg border px-3 py-1.5 hover:bg-stone-50">Rechazó</button></form>
                </div>
            @endif
        </section>

        {{-- Cobro --}}
        @if ($cobrable)
            <section class="rounded-xl bg-white p-5 shadow-sm">
                <h3 class="font-semibold">Cobrar {{ in_array($p->estado, ['cotizado', 'aceptado']) ? 'anticipo' : 'saldo' }}</h3>
                <p class="text-sm text-stone-500">Saldo {{ $dinero($p->saldo) }}{{ $p->falta_anticipo > 0 ? ' · faltan '.$dinero($p->falta_anticipo).' para cubrir el anticipo' : '' }}</p>
                @if (! $cajaAbierta)
                    <p class="mt-2 rounded-lg bg-amber-50 p-3 text-sm text-amber-900">Para cobrar, primero <a href="{{ route('panel.caja') }}" class="underline">abre la caja</a>.</p>
                @else
                    <form method="POST" action="{{ route('panel.especiales.pagar', $p) }}" class="mt-3 flex flex-wrap items-end gap-3 text-sm"
                          x-data="{ monto: {{ $sugerido }}, metodo: 'efectivo', recibido: {{ $sugerido }} }" onsubmit="return confirm('¿Registrar el pago?')">
                        @csrf
                        <label>Monto $<input name="monto" type="number" step="0.01" min="0.01" max="{{ $p->saldo }}" x-model.number="monto" required class="!w-32"></label>
                        <label>Forma de pago
                            <select name="metodo_pago" x-model="metodo" class="!w-40"><option value="efectivo">Efectivo</option><option value="tarjeta">Tarjeta</option><option value="transferencia">Transferencia</option></select></label>
                        <label x-show="metodo === 'efectivo'">Recibido $<input name="recibido" type="number" step="0.01" min="0" x-model.number="recibido" class="!w-32"></label>
                        <div x-show="metodo === 'efectivo'" class="pb-2">Cambio: <b x-text="'$' + Math.max(0, recibido - monto).toFixed(2)"></b></div>
                        <button class="rounded-lg bg-pink-600 px-5 py-2.5 font-medium text-white hover:bg-pink-700">Cobrar e imprimir ticket</button>
                    </form>
                @endif
            </section>
        @endif

        <div class="flex flex-wrap gap-3">
            @if ($p->estado === 'en_preparacion')
                <form method="POST" action="{{ route('panel.especiales.listo', $p) }}">@csrf
                    <button class="rounded-lg bg-green-600 px-5 py-2.5 font-medium text-white hover:bg-green-700">✓ Marcar listo para entregar</button></form>
            @endif
            @if ($p->estado === 'listo' && $p->saldo <= 0)
                <form method="POST" action="{{ route('panel.especiales.entregar', $p) }}">@csrf
                    <button class="rounded-lg bg-green-600 px-5 py-2.5 font-medium text-white hover:bg-green-700">Entregar</button></form>
            @endif
            @if ($p->activo())
                <form method="POST" action="{{ route('panel.especiales.cancelar', $p) }}" class="ml-auto flex items-center gap-2"
                      onsubmit="const m = prompt('¿Cancelar el pedido especial? Escribe el motivo:'); if (m === null) return false; this.motivo.value = m;">
                    @csrf <input type="hidden" name="motivo">
                    @if ($p->pagado > 0)
                        <label class="flex items-center gap-1 text-sm"><input type="checkbox" name="devolver" value="1"> Devolver {{ $dinero($p->pagado) }} en efectivo</label>
                    @endif
                    <button class="rounded-lg border border-red-300 px-4 py-2.5 text-red-700 hover:bg-red-50">Cancelar pedido</button>
                </form>
            @endif
        </div>
    </div>

    {{-- Pagos --}}
    <aside class="h-fit rounded-xl bg-white p-5 shadow-sm">
        <h3 class="font-semibold">Pagos</h3>
        <dl class="mt-2 space-y-1 text-sm">
            <div class="flex justify-between"><dt>Total</dt><dd>{{ $p->precio_total ? $dinero($p->precio_total) : 'por cotizar' }}</dd></div>
            <div class="flex justify-between"><dt>Pagado</dt><dd class="text-green-700">{{ $dinero($p->pagado) }}</dd></div>
            <div class="flex justify-between border-t pt-1 font-semibold"><dt>Saldo</dt><dd>{{ $dinero($p->saldo) }}</dd></div>
        </dl>
        <ul class="mt-3 divide-y text-sm">
            @forelse ($p->pagos as $pg)
                <li class="flex items-center justify-between gap-2 py-2">
                    <div><b>{{ \App\Models\PagoEspecial::TIPOS[$pg->tipo] }}</b> <span class="font-mono text-xs">{{ $pg->folio }}</span>
                        <div class="text-xs text-stone-500">{{ $pg->fecha->format('d/m H:i') }} · {{ $pg->usuario->nombre }} · {{ $pg->metodo_pago }}</div></div>
                    <div class="text-right"><div class="{{ $pg->monto < 0 ? 'text-red-600' : '' }}">{{ $dinero($pg->monto) }}</div>
                        <a href="{{ route('panel.especiales.ticket', [$pg, 'ver' => 1]) }}" target="_blank" class="text-xs text-pink-700 hover:underline">Ver</a> · <a href="{{ route('panel.especiales.ticket', $pg) }}" target="_blank" class="text-xs text-pink-700 hover:underline">Imprimir</a></div>
                </li>
            @empty
                <li class="py-2 text-stone-500">Sin pagos aún.</li>
            @endforelse
        </ul>
    </aside>
</div>
@endsection
