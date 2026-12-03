@props(['producto', 'tam' => 'h-12 w-12'])
@if ($producto->imagen)
    <img src="{{ asset('uploads/'.$producto->imagen) }}" alt="{{ $producto->nombre }}" title="{{ $producto->nombre }}"
         {{ $attributes->merge(['class' => "$tam shrink-0 rounded-lg object-cover bg-stone-100"]) }}>
@else
    <div title="{{ $producto->nombre }}" {{ $attributes->merge(['class' => "$tam shrink-0 flex items-center justify-center rounded-lg bg-stone-100 text-xl"]) }}>🍬</div>
@endif
