@extends('layouts.panel')
@section('titulo', 'Corte de caja #'.$corte->id)

@php $dinero = fn ($n) => '$'.number_format((float) $n, 2); @endphp

@section('contenido')
<div class="mx-auto max-w-lg rounded-xl bg-white p-6 shadow-sm">
    <div class="flex items-start justify-between">
        <div>
            <h2 class="text-lg font-semibold">Corte #{{ $corte->id }}</h2>
            <p class="text-sm text-stone-500">
                Abrió {{ $corte->abiertoPor->nombre }} · {{ $corte->abierto_en->format('d/m/Y H:i') }}<br>
                @if ($corte->cerrado_en)
                    Cerró {{ $corte->cerradoPor?->nombre }} · {{ $corte->cerrado_en->format('d/m/Y H:i') }}<br>
                    Autorizó {{ $corte->autorizadoPor?->nombre }}
                @else
                    <span class="font-medium text-green-700">Abierta</span>
                @endif
            </p>
        </div>
        <div class="flex gap-2 print:hidden">
            <a href="{{ route('panel.caja.corte.ticket', [$corte, 'ver' => 1]) }}" target="_blank" class="rounded-lg border border-stone-300 px-3 py-1.5 text-sm">👁 Ver ticket de corte</a>
            <a href="{{ route('panel.caja.corte.ticket', $corte) }}" target="_blank" class="rounded-lg bg-stone-800 px-3 py-1.5 text-sm text-white">🖨 Imprimir ticket de corte</a>
            <button onclick="window.print()" class="rounded-lg border px-3 py-1.5 text-sm">Imprimir página</button>
        </div>
    </div>

    <dl class="mt-5 space-y-2 text-sm">
        <div class="flex justify-between"><dt>Fondo inicial</dt><dd>{{ $dinero($corte->fondo_inicial) }}</dd></div>
        @foreach (['efectivo' => 'Efectivo', 'tarjeta' => 'Tarjeta', 'transferencia' => 'Transferencia'] as $m => $texto)
            <div class="flex justify-between"><dt>{{ $texto }} ({{ $resumen['por_metodo'][$m]->ventas ?? 0 }} ventas)</dt><dd>{{ $dinero($resumen['por_metodo'][$m]->total ?? 0) }}</dd></div>
        @endforeach
        <div class="flex justify-between border-t pt-2 font-semibold"><dt>Total vendido</dt><dd>{{ $dinero($resumen['total']) }}</dd></div>
        @if ($resumen['especiales_total'] != 0)<div class="flex justify-between text-violet-800"><dt>🎁 Pedidos especiales (anticipos y liquidaciones)</dt><dd>{{ $dinero($resumen['especiales_total']) }}</dd></div>@endif
        @if ($corte->cerrado_en)
            <div class="flex justify-between border-t pt-2"><dt>Efectivo esperado</dt><dd>{{ $dinero($corte->efectivo_esperado) }}</dd></div>
            <div class="flex justify-between"><dt>Efectivo contado</dt><dd>{{ $dinero($corte->efectivo_contado) }}</dd></div>
            @php $d = (float) $corte->diferencia; @endphp
            <div class="flex justify-between rounded-lg p-3 text-base font-semibold {{ $d == 0 ? 'bg-green-50 text-green-800' : ($d < 0 ? 'bg-red-50 text-red-800' : 'bg-amber-50 text-amber-800') }}">
                <dt>{{ $d == 0 ? 'Cuadra exacto' : ($d < 0 ? 'Faltante' : 'Sobrante') }}</dt><dd>{{ $dinero(abs($d)) }}</dd>
            </div>
        @endif
    </dl>
    @if ($corte->notas)
        <p class="mt-4 rounded-lg bg-stone-50 p-3 text-sm">📝 <b>{{ $corte->cerradoPor?->nombre }}:</b> {{ $corte->notas }}</p>
    @endif
    @if ($corte->notas_autorizacion)
        <p class="mt-2 rounded-lg bg-green-50 p-3 text-sm">✓ <b>{{ $corte->autorizadoPor?->nombre }} (autorizó):</b> {{ $corte->notas_autorizacion }}</p>
    @endif
</div>
@endsection
