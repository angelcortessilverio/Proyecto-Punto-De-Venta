@props(['estado'])
@php
    $estilos = [
        'pendiente' => ['Apartado', 'bg-amber-100 text-amber-800'],
        'surtiendo' => ['Preparando', 'bg-blue-100 text-blue-800'],
        'listo' => ['Listo para recoger', 'bg-green-100 text-green-800'],
        'entregado' => ['Entregado', 'bg-stone-200 text-stone-700'],
        'vencido' => ['Vencido', 'bg-red-100 text-red-700'],
        'cancelado' => ['Cancelado', 'bg-stone-100 text-stone-500'],
    ];
    [$texto, $clase] = $estilos[$estado] ?? [$estado, 'bg-stone-100'];
@endphp
<span {{ $attributes->merge(['class' => "inline-block rounded-full px-2.5 py-0.5 text-xs font-medium $clase"]) }}>{{ $texto }}</span>
