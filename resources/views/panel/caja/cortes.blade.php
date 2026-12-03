@extends('layouts.panel')
@section('titulo', 'Cortes de caja')

@section('contenido')
<div class="overflow-x-auto rounded-xl bg-white shadow-sm">
    <table class="w-full text-sm">
        <thead class="bg-stone-50 text-left text-stone-500">
            <tr class="[&>th]:px-4 [&>th]:py-2"><th>#</th><th>Abrió</th><th>Cerró</th><th>Autorizó</th><th class="text-right">Esperado</th><th class="text-right">Contado</th><th class="text-right">Diferencia</th><th></th></tr>
        </thead>
        <tbody class="divide-y divide-stone-100">
        @forelse ($cortes as $c)
            <tr class="[&>td]:px-4 [&>td]:py-2">
                <td>{{ $c->id }}</td>
                <td>{{ $c->abiertoPor->nombre }}<div class="text-xs text-stone-500">{{ $c->abierto_en->format('d/m/Y H:i') }}</div></td>
                <td>{{ $c->cerradoPor?->nombre ?? 'Abierta' }}<div class="text-xs text-stone-500">{{ $c->cerrado_en?->format('d/m/Y H:i') }}</div></td>
                <td>{{ $c->autorizadoPor?->nombre ?? '—' }}</td>
                <td class="text-right">{{ $c->efectivo_esperado !== null ? '$'.number_format($c->efectivo_esperado, 2) : '—' }}</td>
                <td class="text-right">{{ $c->efectivo_contado !== null ? '$'.number_format($c->efectivo_contado, 2) : '—' }}</td>
                <td class="text-right font-medium {{ $c->diferencia < 0 ? 'text-red-600' : ($c->diferencia > 0 ? 'text-amber-600' : 'text-green-700') }}">
                    {{ $c->diferencia !== null ? '$'.number_format($c->diferencia, 2) : '—' }}
                </td>
                <td class="text-right"><a href="{{ route('panel.caja.corte', $c) }}" class="text-pink-700 hover:underline">Ver</a></td>
            </tr>
        @empty
            <tr><td colspan="8" class="px-4 py-6 text-stone-500">Aún no hay cortes.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
<div class="mt-4">{{ $cortes->links() }}</div>
@endsection
