@props(['p'])
@php [$texto, $clase] = $p->etiqueta_estado; @endphp
<span {{ $attributes->merge(['class' => "inline-block rounded-full px-2.5 py-0.5 text-xs font-medium $clase"]) }}>{{ $texto }}</span>
