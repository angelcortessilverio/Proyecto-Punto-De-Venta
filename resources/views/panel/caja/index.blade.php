@extends('layouts.panel')
@section('titulo', 'Caja y corte')

@php
    $dinero = fn ($n) => '$'.number_format((float) $n, 2);
    $soyEncargado = auth()->user()->tieneNivel(\App\Models\Rol::ENCARGADO);
@endphp

@section('contenido')
<div class="mb-4 flex justify-end gap-4 text-sm">
    <a href="{{ route('panel.ticket.prueba') }}" target="_blank" class="text-stone-500 hover:underline">🖨 Probar impresora de tickets</a>
    @if ($soyEncargado)
        <a href="{{ route('panel.caja.solicitudes') }}" class="text-pink-700 hover:underline">Solicitudes de corte →</a>
        <a href="{{ route('panel.caja.cortes') }}" class="text-pink-700 hover:underline">Ver cortes anteriores →</a>
    @endif
</div>

@if (! $corte)
    <form method="POST" action="{{ route('panel.caja.abrir') }}" class="mx-auto max-w-md space-y-4 rounded-xl bg-white p-6 shadow-sm">
        @csrf
        <h2 class="text-lg font-semibold">La caja está cerrada</h2>
        <p class="text-sm text-stone-500">Cuenta el efectivo con el que inicias (el fondo para dar cambio) y abre la caja.</p>
        <label class="block">
            <span class="text-sm font-medium">Fondo inicial</span>
            <input name="fondo_inicial" type="number" step="0.01" min="0" value="{{ old('fondo_inicial', 0) }}" required autofocus class="text-2xl">
        </label>
        <button class="w-full rounded-lg bg-pink-600 py-3 font-medium text-white hover:bg-pink-700">Abrir caja</button>
    </form>
@else
    <div class="grid gap-6 lg:grid-cols-2">
        <section class="rounded-xl bg-white p-6 shadow-sm">
            <h2 class="text-lg font-semibold">Caja abierta</h2>
            <p class="text-sm text-stone-500">Por {{ $corte->abiertoPor->nombre }} el {{ $corte->abierto_en->format('d/m/Y H:i') }}</p>
            <dl class="mt-4 space-y-2 text-sm">
                <div class="flex justify-between"><dt>Fondo inicial</dt><dd>{{ $dinero($corte->fondo_inicial) }}</dd></div>
                @foreach (['efectivo' => 'Efectivo', 'tarjeta' => 'Tarjeta', 'transferencia' => 'Transferencia'] as $m => $texto)
                    <div class="flex justify-between"><dt>Ventas en {{ strtolower($texto) }} ({{ $resumen['por_metodo'][$m]->ventas ?? 0 }})</dt><dd>{{ $dinero($resumen['por_metodo'][$m]->total ?? 0) }}</dd></div>
                @endforeach
                <div class="flex justify-between border-t pt-2 font-semibold"><dt>Total vendido ({{ $resumen['ventas'] }} ventas)</dt><dd>{{ $dinero($resumen['total']) }}</dd></div>
                @if ($resumen['especiales_total'] != 0)<div class="flex justify-between text-violet-800"><dt>🎁 Pedidos especiales (anticipos y liquidaciones)</dt><dd>{{ $dinero($resumen['especiales_total']) }}</dd></div>@endif
                @if ($resumen['canceladas'])
                    <div class="flex justify-between text-stone-500"><dt>Ventas canceladas</dt><dd>{{ $resumen['canceladas'] }}</dd></div>
                @endif
                <div class="flex justify-between rounded-lg bg-pink-50 p-3 text-base font-semibold text-pink-800"><dt>Efectivo que debe haber en caja</dt><dd>{{ $dinero($resumen['efectivo_esperado']) }}</dd></div>
            </dl>
            @unless ($pendiente)
                <a href="{{ route('panel.venta') }}" class="mt-4 inline-block rounded-lg bg-pink-600 px-4 py-2 text-white hover:bg-pink-700">Ir a vender →</a>
            @endunless
        </section>

        @if ($pendiente)
            {{-- Esperando autorización a distancia --}}
            <section class="space-y-4 rounded-xl border-2 border-amber-300 bg-amber-50 p-6 shadow-sm">
                <h2 class="text-lg font-semibold text-amber-900">⏳ Corte esperando autorización</h2>
                <p class="text-sm text-amber-900">
                    {{ $pendiente->solicitante->nombre }} lo envió el {{ $pendiente->creado_en->format('d/m/Y H:i') }}.
                    Un encargado, el dueño o el administrador debe autorizarlo desde su panel. <b>Mientras tanto no se puede vender ni cobrar pedidos.</b>
                </p>
                <dl class="space-y-1 text-sm">
                    <div class="flex justify-between"><dt>Efectivo contado</dt><dd class="font-semibold">{{ $dinero($pendiente->efectivo_contado) }}</dd></div>
                    <div class="flex justify-between"><dt>Efectivo esperado</dt><dd>{{ $dinero($pendiente->efectivo_esperado) }}</dd></div>
                    @if ($pendiente->notas_empleado)<div class="pt-1 text-stone-700">📝 {{ $pendiente->notas_empleado }}</div>@endif
                </dl>
                <div class="flex flex-wrap gap-2">
                    <a href="{{ route('panel.caja') }}" class="rounded-lg border border-amber-400 px-4 py-2 text-sm">↻ Revisar si ya la autorizaron</a>
                    <form method="POST" action="{{ route('panel.caja.retirar', $pendiente) }}" onsubmit="return confirm('¿Retirar la solicitud? La caja sigue abierta.')">
                        @csrf <button class="rounded-lg px-4 py-2 text-sm text-red-700 hover:bg-red-50">Retirar solicitud (volver a contar)</button>
                    </form>
                </div>
            </section>
        @else
            <div class="space-y-4" x-data="{ modo: @js($soyEncargado ? 'aqui' : 'distancia') }">
                @if ($rechazada)
                    <div class="rounded-xl border border-red-300 bg-red-50 p-4 text-sm text-red-900">
                        <b>{{ $rechazada->resolutor?->nombre }}</b> rechazó el corte el {{ $rechazada->resuelto_en->format('d/m/Y H:i') }}:
                        <div class="mt-1">“{{ $rechazada->notas_encargado }}”</div>
                        <div class="mt-1 text-xs">Revisa, vuelve a contar y envía otra solicitud.</div>
                    </div>
                @endif

                <section class="space-y-4 rounded-xl bg-white p-6 shadow-sm">
                    <h2 class="text-lg font-semibold">Hacer corte de caja</h2>

                    @unless ($soyEncargado)
                        <div class="grid grid-cols-2 gap-2 text-sm">
                            <button type="button" @click="modo = 'distancia'" :class="modo === 'distancia' ? 'border-pink-600 bg-pink-50 text-pink-800' : 'border-stone-200'"
                                    class="rounded-lg border-2 px-3 py-2 font-medium">📨 Enviar a un encargado</button>
                            <button type="button" @click="modo = 'aqui'" :class="modo === 'aqui' ? 'border-pink-600 bg-pink-50 text-pink-800' : 'border-stone-200'"
                                    class="rounded-lg border-2 px-3 py-2 font-medium">🔑 El encargado está aquí</button>
                        </div>
                    @endunless

                    {{-- Solicitud a distancia --}}
                    <form x-show="modo === 'distancia'" method="POST" action="{{ route('panel.caja.solicitar') }}" class="space-y-4"
                          onsubmit="return confirm('¿Enviar la solicitud de corte? No se podrá vender hasta que la autoricen.')">
                        @csrf
                        <label class="block">
                            <span class="text-sm font-medium">Efectivo contado en caja</span>
                            <input name="efectivo_contado" type="number" step="0.01" min="0" required class="text-2xl">
                        </label>
                        <label class="block">
                            <span class="text-sm font-medium">Notas para el encargado (opcional)</span>
                            <textarea name="notas" rows="2" placeholder="Ej. faltan $20, se dio cambio de más a un cliente"></textarea>
                        </label>
                        <button class="w-full rounded-lg bg-pink-600 py-3 font-medium text-white hover:bg-pink-700">Enviar solicitud de corte</button>
                    </form>

                    {{-- Corte en persona --}}
                    <form x-show="modo === 'aqui'" method="POST" action="{{ route('panel.caja.cerrar') }}" class="space-y-4"
                          onsubmit="return confirm('¿Hacer el corte y cerrar la caja?')">
                        @csrf
                        <label class="block">
                            <span class="text-sm font-medium">Efectivo contado en caja</span>
                            <input name="efectivo_contado" type="number" step="0.01" min="0" value="{{ old('efectivo_contado') }}" required class="text-2xl">
                        </label>
                        <label class="block">
                            <span class="text-sm font-medium">Notas (opcional)</span>
                            <textarea name="notas" rows="2">{{ old('notas') }}</textarea>
                        </label>
                        @if ($soyEncargado)
                            <p class="rounded-lg bg-stone-50 p-3 text-sm text-stone-600">Lo autorizas tú como {{ strtolower(auth()->user()->rol->nombre) }}.</p>
                        @else
                            <fieldset class="space-y-3 rounded-lg border border-amber-300 bg-amber-50 p-4">
                                <legend class="px-1 text-sm font-medium text-amber-800">Autorización del encargado</legend>
                                <label class="block text-sm">Usuario del encargado
                                    <input name="autoriza_usuario" value="{{ old('autoriza_usuario') }}" :required="modo === 'aqui'" autocomplete="off">
                                </label>
                                <label class="block text-sm">Contraseña del encargado
                                    <input name="autoriza_password" type="password" :required="modo === 'aqui'" autocomplete="new-password">
                                </label>
                            </fieldset>
                        @endif
                        <button class="w-full rounded-lg bg-stone-800 py-3 font-medium text-white hover:bg-stone-900">Hacer corte y cerrar caja</button>
                    </form>
                </section>
            </div>
        @endif
    </div>
@endif
@endsection
