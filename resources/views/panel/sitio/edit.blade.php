@extends('layouts.panel')
@section('titulo', 'Personalizar tienda')

@section('contenido')
<div class="grid gap-6 lg:grid-cols-2">
    <form method="POST" action="{{ route('panel.sitio.update') }}" enctype="multipart/form-data" class="space-y-4 rounded-xl bg-white p-6 shadow-sm"
          x-data="{ c1: @js($config['color_primario'] ?? '#E91E63'), c2: @js($config['color_secundario'] ?? '#FFC107'), logo: @js(! empty($config['logo']) ? asset('uploads/'.$config['logo']) : null) }">
        @csrf @method('PUT')
        <h2 class="font-semibold">Datos y apariencia</h2>

        @foreach ($textos as $k => $etiqueta)
            <label class="block text-sm">{{ $etiqueta }}
                <input name="{{ $k }}" value="{{ old($k, $config[$k] ?? '') }}" @required($k === 'nombre_tienda')
                       placeholder="{{ ['horario' => 'Ej. Lun a Sáb 9:00 a 20:00', 'direccion' => 'Calle, número, colonia'][$k] ?? '' }}">
            </label>
        @endforeach

        <label class="block text-sm">Ancho del papel de la impresora de tickets
            <select name="ancho_ticket">
                @foreach ($anchosTicket as $mm => $texto)
                    <option value="{{ $mm }}" @selected(old('ancho_ticket', $config['ancho_ticket'] ?? '80') == $mm)>{{ $texto }}</option>
                @endforeach
            </select>
            <span class="text-xs text-stone-500">Mídelo en el rollo de papel. Para probar: <a href="{{ route('panel.ticket.prueba') }}" target="_blank" class="text-pink-700 underline">imprimir ticket de prueba</a></span>
        </label>

        <div class="grid grid-cols-2 gap-4">
            <label class="block text-sm">Color principal
                <div class="mt-1 flex items-center gap-2"><input type="color" name="color_primario" x-model="c1" class="!mt-0 h-10 !w-14 !p-1"><span class="font-mono text-xs" x-text="c1"></span></div>
            </label>
            <label class="block text-sm">Color de acento
                <div class="mt-1 flex items-center gap-2"><input type="color" name="color_secundario" x-model="c2" class="!mt-0 h-10 !w-14 !p-1"><span class="font-mono text-xs" x-text="c2"></span></div>
            </label>
        </div>

        <div class="text-sm">
            Logo
            <div class="mt-1 flex items-center gap-3">
                <div class="flex h-16 w-40 items-center justify-center rounded-lg" :style="`background:${c1}`">
                    <img x-show="logo" :src="logo" alt="" class="max-h-12 max-w-36">
                    <span x-show="!logo" class="text-2xl">🍬</span>
                </div>
                <label class="cursor-pointer rounded-lg border border-pink-300 bg-pink-50 px-3 py-2 text-pink-700 hover:bg-pink-100">
                    📷 Elegir logo
                    <input type="file" name="logo" accept="image/*" class="sr-only" @change="logo = URL.createObjectURL($event.target.files[0])">
                </label>
                @if (! empty($config['logo']))
                    <label class="flex items-center gap-1 text-xs"><input type="checkbox" name="quitar_logo" value="1"> Quitar</label>
                @endif
            </div>
        </div>

        <div class="rounded-lg border p-3 text-sm">
            <div class="mb-2 text-xs text-stone-500">Vista previa del encabezado</div>
            <div class="flex items-center justify-between rounded-lg px-4 py-3 text-white" :style="`background:${c1}`">
                <b>{{ $config['nombre_tienda'] ?? 'El Ofertón' }}</b>
                <span class="rounded-full px-2 py-0.5 text-xs font-bold text-stone-900" :style="`background:${c2}`">🛒 3</span>
            </div>
        </div>

        <button class="rounded-lg bg-pink-600 px-5 py-2.5 text-white hover:bg-pink-700">Guardar cambios</button>
        <a href="{{ route('tienda.inicio') }}" target="_blank" class="ml-2 text-sm text-pink-700 hover:underline">Ver tienda ↗</a>
    </form>

    <div class="space-y-4 rounded-xl bg-white p-6 shadow-sm">
        <h2 class="font-semibold">Banners del inicio</h2>
        <p class="text-sm text-stone-500">Imágenes que rotan arriba en la página principal. Tamaño recomendado: 1500 × 500 px.</p>

        @foreach ($banners as $b)
            <div class="rounded-lg border p-3 {{ $b->activo ? '' : 'opacity-60' }}">
                <img src="{{ asset('uploads/'.$b->imagen) }}" alt="" class="aspect-[3/1] w-full rounded object-cover">
                <form method="POST" action="{{ route('panel.banners.update', $b) }}" class="mt-2 grid grid-cols-6 items-end gap-2 text-sm">
                    @csrf @method('PUT')
                    <label class="col-span-3">Título<input name="titulo" value="{{ $b->titulo }}"></label>
                    <label class="col-span-1">Orden<input name="orden" type="number" min="0" value="{{ $b->orden }}"></label>
                    <label class="col-span-2 flex items-center gap-1 pb-2"><input type="hidden" name="activo" value="0"><input type="checkbox" name="activo" value="1" @checked($b->activo)> Visible</label>
                    <label class="col-span-6">Producto que se muestra al dar clic
                        <select name="producto_id"><option value="">— Ninguno (solo imagen) —</option>
                            @foreach ($productos as $p)<option value="{{ $p->id }}" @selected($b->producto_id == $p->id)>{{ $p->nombre }}</option>@endforeach
                        </select>
                    </label>
                    <div class="col-span-6 flex gap-2">
                        <button class="rounded-lg border px-3 py-1.5">Guardar</button>
                        <button form="borrar-banner-{{ $b->id }}" class="rounded-lg px-3 py-1.5 text-red-600 hover:bg-red-50">Borrar</button>
                    </div>
                </form>
                <form id="borrar-banner-{{ $b->id }}" method="POST" action="{{ route('panel.banners.destroy', $b) }}" onsubmit="return confirm('¿Borrar este banner?')">@csrf @method('DELETE')</form>
            </div>
        @endforeach

        <form method="POST" action="{{ route('panel.banners.store') }}" enctype="multipart/form-data" class="space-y-2 border-t pt-4 text-sm"
              x-data="{ vista: null }">
            @csrf
            <div class="font-medium">Agregar banner</div>
            <label class="flex aspect-[3/1] cursor-pointer items-center justify-center overflow-hidden rounded-lg border-2 border-dashed border-stone-300 bg-stone-50 hover:border-pink-400">
                <img x-show="vista" :src="vista" alt="" class="h-full w-full object-cover">
                <span x-show="!vista" class="text-stone-500">📷 Haz clic para elegir la imagen</span>
                <input type="file" name="imagen" accept="image/*" required class="sr-only" @change="vista = URL.createObjectURL($event.target.files[0])">
            </label>
            <input name="titulo" placeholder="Título (opcional)">
            <label class="block">Producto que se muestra al dar clic
                <select name="producto_id"><option value="">— Ninguno (solo imagen) —</option>
                    @foreach ($productos as $p)<option value="{{ $p->id }}">{{ $p->nombre }}</option>@endforeach
                </select>
            </label>
            <button class="rounded-lg bg-pink-600 px-4 py-2 text-white hover:bg-pink-700">Agregar banner</button>
        </form>
    </div>
</div>
@endsection
