@extends('layouts.panel')
@section('titulo', 'Solicitudes de corte')

@php $dinero = fn ($n) => '$'.number_format((float) $n, 2); @endphp

@section('contenido')
@forelse ($pendientes as $s)
    @php $r = $resumenes[$s->id]; $dif = $s->diferencia; @endphp
    <div class="mb-6 grid gap-6 rounded-xl border-2 border-amber-300 bg-white p-6 shadow-sm lg:grid-cols-2">
        <div>
            <h2 class="text-lg font-semibold">⏳ {{ $s->solicitante->nombre }} pide autorizar el corte</h2>
            <p class="text-sm text-stone-500">Enviado el {{ $s->creado_en->format('d/m/Y H:i') }} ({{ $s->creado_en->diffForHumans() }}) ·
                caja abierta por {{ $s->corte->abiertoPor->nombre }} el {{ $s->corte->abierto_en->format('d/m/Y H:i') }}</p>
            <dl class="mt-4 space-y-1.5 text-sm">
                <div class="flex justify-between"><dt>Fondo inicial</dt><dd>{{ $dinero($s->corte->fondo_inicial) }}</dd></div>
                @foreach (['efectivo' => 'Efectivo', 'tarjeta' => 'Tarjeta', 'transferencia' => 'Transferencia'] as $m => $t)
                    <div class="flex justify-between"><dt>{{ $t }} ({{ $r['por_metodo'][$m]->ventas ?? 0 }} ventas)</dt><dd>{{ $dinero($r['por_metodo'][$m]->total ?? 0) }}</dd></div>
                @endforeach
                <div class="flex justify-between border-t pt-2 font-semibold"><dt>Total vendido</dt><dd>{{ $dinero($r['total']) }}</dd></div>
                @if ($r['especiales_total'] != 0)<div class="flex justify-between text-violet-800"><dt>🎁 Pedidos especiales</dt><dd>{{ $dinero($r['especiales_total']) }}</dd></div>@endif
                <div class="flex justify-between border-t pt-2"><dt>Efectivo esperado</dt><dd>{{ $dinero($r['efectivo_esperado']) }}</dd></div>
                <div class="flex justify-between"><dt>Efectivo contado por {{ $s->solicitante->nombre }}</dt><dd class="font-semibold">{{ $dinero($s->efectivo_contado) }}</dd></div>
                <div class="flex justify-between rounded-lg p-2 font-semibold {{ $dif == 0 ? 'bg-green-50 text-green-800' : ($dif < 0 ? 'bg-red-50 text-red-800' : 'bg-amber-50 text-amber-800') }}">
                    <dt>{{ $dif == 0 ? 'Cuadra exacto' : ($dif < 0 ? 'Faltante' : 'Sobrante') }}</dt><dd>{{ $dinero(abs($dif)) }}</dd>
                </div>
            </dl>
            @if ($s->notas_empleado)
                <p class="mt-3 rounded-lg bg-stone-50 p-3 text-sm">📝 <b>{{ $s->solicitante->nombre }}:</b> {{ $s->notas_empleado }}</p>
            @endif
        </div>

        <form method="POST" action="{{ route('panel.caja.resolver', $s) }}" class="flex flex-col gap-3" x-data="{ decision: null }">
            @csrf
            <label class="block flex-1 text-sm font-medium">Tus notas
                <textarea name="notas_encargado" rows="5" placeholder="Ej. Revisado, el faltante se descuenta del turno. / Vuelve a contar los billetes de 50."
                          :required="decision === 'rechazar'">{{ old('notas_encargado') }}</textarea>
                <span class="text-xs font-normal text-stone-500">Obligatorias si rechazas, para que el empleado sepa qué revisar.</span>
            </label>
            <div class="grid grid-cols-2 gap-2">
                <button name="decision" value="autorizar" @click="decision = 'autorizar'"
                        onclick="return confirm('¿Autorizar el corte y cerrar la caja?')"
                        class="rounded-lg bg-green-600 py-3 font-medium text-white hover:bg-green-700">✓ Autorizar y cerrar caja</button>
                <button name="decision" value="rechazar" @click="decision = 'rechazar'"
                        class="rounded-lg border-2 border-red-300 py-3 font-medium text-red-700 hover:bg-red-50">✕ Rechazar</button>
            </div>
        </form>
    </div>
@empty
    <div class="mb-6 rounded-xl bg-white p-6 text-stone-500 shadow-sm">No hay solicitudes de corte pendientes. ✓</div>
@endforelse

<div class="overflow-x-auto rounded-xl bg-white shadow-sm">
    <div class="px-4 pt-4 font-semibold">Atendidas recientemente</div>
    <table class="mt-2 w-full text-sm">
        <thead class="bg-stone-50 text-left text-stone-500">
            <tr class="[&>th]:px-4 [&>th]:py-2"><th>Enviada</th><th>Por</th><th class="text-right">Contado</th><th>Resultado</th><th>Atendió</th><th>Notas del encargado</th></tr>
        </thead>
        <tbody class="divide-y divide-stone-100">
        @forelse ($recientes as $s)
            <tr class="[&>td]:px-4 [&>td]:py-2">
                <td>{{ $s->creado_en->format('d/m H:i') }}</td>
                <td>{{ $s->solicitante->nombre }}</td>
                <td class="text-right">{{ $dinero($s->efectivo_contado) }}</td>
                <td class="{{ ['autorizada' => 'text-green-700', 'rechazada' => 'text-red-700'][$s->estado] ?? 'text-stone-500' }} capitalize">{{ $s->estado }}</td>
                <td>{{ $s->resolutor?->nombre ?? '—' }}</td>
                <td class="text-stone-600">{{ $s->notas_encargado }}</td>
            </tr>
        @empty
            <tr><td colspan="6" class="px-4 py-4 text-stone-500">Nada aún.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
@endsection
