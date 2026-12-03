@extends('layouts.panel')
@section('titulo', 'Temporadas')

@php
    $modos = ['auto' => 'Automático (por fechas)', 'mostrar' => 'Mostrar siempre', 'ocultar' => 'Ocultar'];
@endphp

@section('contenido')
<p class="mb-4 text-sm text-stone-600">Los productos ligados a una temporada solo se ven en la tienda mientras la temporada está visible.
    En <b>Automático</b> se muestra entre sus fechas (si “se repite cada año”, solo cuentan día y mes). Con los botones la puedes mostrar u ocultar a mano.</p>

<div class="grid gap-6 lg:grid-cols-3">
    <div class="space-y-3 lg:col-span-2">
        @foreach ($temporadas as $t)
            <div class="rounded-xl bg-white p-4 shadow-sm" x-data="{ editar: false }">
                <div class="flex flex-wrap items-center gap-3">
                    <div class="text-3xl">{{ $t->emoji ?: '📅' }}</div>
                    <div class="min-w-0 flex-1">
                        <div class="font-semibold">{{ $t->nombre }}
                            <span class="ml-1 rounded-full px-2 py-0.5 text-xs {{ $t->visible ? 'bg-green-100 text-green-800' : 'bg-stone-100 text-stone-500' }}">
                                {{ $t->visible ? 'Visible ahora' : 'Oculta ahora' }}</span>
                        </div>
                        <div class="text-sm text-stone-500">{{ $t->rango }} · {{ $t->productos_count }} producto(s) · {{ $t->modelos_count }} modelo(s) especiales</div>
                    </div>
                    <div class="flex overflow-hidden rounded-lg border text-xs">
                        @foreach (['auto' => 'Auto', 'mostrar' => 'Mostrar', 'ocultar' => 'Ocultar'] as $m => $txt)
                            <form method="POST" action="{{ route('panel.temporadas.update', $t) }}">
                                @csrf @method('PUT')
                                <input type="hidden" name="solo_modo" value="1"><input type="hidden" name="modo" value="{{ $m }}">
                                <button class="px-3 py-1.5 {{ $t->modo === $m ? 'bg-pink-600 text-white' : 'hover:bg-stone-50' }}">{{ $txt }}</button>
                            </form>
                        @endforeach
                    </div>
                    <button type="button" @click="editar = !editar" class="text-sm text-pink-700 hover:underline">Editar</button>
                </div>

                <form x-show="editar" x-cloak method="POST" action="{{ route('panel.temporadas.update', $t) }}" class="mt-3 grid gap-3 border-t pt-3 text-sm sm:grid-cols-6">
                    @csrf @method('PUT')
                    <label class="sm:col-span-3">Nombre<input name="nombre" value="{{ $t->nombre }}" required></label>
                    <label>Emoji<input name="emoji" value="{{ $t->emoji }}" maxlength="8"></label>
                    <label class="sm:col-span-2">Modo
                        <select name="modo">@foreach ($modos as $k => $v)<option value="{{ $k }}" @selected($t->modo === $k)>{{ $v }}</option>@endforeach</select></label>
                    <label class="sm:col-span-2">Empieza<input type="date" name="inicia" value="{{ $t->inicia->toDateString() }}" required></label>
                    <label class="sm:col-span-2">Termina<input type="date" name="termina" value="{{ $t->termina->toDateString() }}" required></label>
                    <label class="flex items-center gap-2 pt-6 sm:col-span-2"><input type="checkbox" name="repetir_anual" value="1" @checked($t->repetir_anual)> Se repite cada año</label>
                    <label class="sm:col-span-6">Texto para la tienda (opcional)<input name="descripcion" value="{{ $t->descripcion }}" maxlength="500" placeholder="Ej. Encarga tus arreglos con 3 días de anticipación"></label>
                    <div class="flex gap-2 sm:col-span-6">
                        <button class="rounded-lg bg-pink-600 px-4 py-2 text-white">Guardar</button>
                        <button type="button" @click="editar = false" class="rounded-lg border px-4 py-2">Cancelar</button>
                        <button form="borrar-t{{ $t->id }}" class="ml-auto text-red-600 hover:underline">Borrar</button>
                    </div>
                </form>
                <form id="borrar-t{{ $t->id }}" method="POST" action="{{ route('panel.temporadas.destroy', $t) }}" onsubmit="return confirm('¿Borrar la temporada?')">@csrf @method('DELETE')</form>
            </div>
        @endforeach
    </div>

    <form method="POST" action="{{ route('panel.temporadas.store') }}" class="h-fit space-y-3 rounded-xl bg-white p-5 text-sm shadow-sm">
        @csrf
        <h2 class="font-semibold">Nueva temporada</h2>
        <div class="grid grid-cols-4 gap-2">
            <label class="col-span-3">Nombre<input name="nombre" required placeholder="Ej. Día del Niño"></label>
            <label>Emoji<input name="emoji" maxlength="8" placeholder="🎈"></label>
        </div>
        <div class="grid grid-cols-2 gap-2">
            <label>Empieza<input type="date" name="inicia" required></label>
            <label>Termina<input type="date" name="termina" required></label>
        </div>
        <label class="flex items-center gap-2"><input type="checkbox" name="repetir_anual" value="1" checked> Se repite cada año</label>
        <label>Modo<select name="modo">@foreach ($modos as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></label>
        <button class="w-full rounded-lg bg-pink-600 py-2 font-medium text-white">Crear temporada</button>
    </form>
</div>

{{-- Catálogo de modelos para pedidos especiales --}}
<section class="mt-8">
    <h2 class="text-lg font-semibold">Modelos para pedidos especiales</h2>
    <p class="text-sm text-stone-600">Lo que el cliente puede encargar (arreglos, cajas de chocolates, dulceros…). El precio es “desde”, de referencia; el precio final se pone al cotizar.
        Un modelo ligado a una temporada solo se ofrece mientras esa temporada esté visible.</p>

    <div class="mt-3 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        @foreach ($modelos as $m)
            <form method="POST" action="{{ route('panel.modelos.update', $m) }}" enctype="multipart/form-data"
                  class="space-y-2 rounded-xl bg-white p-3 text-sm shadow-sm {{ $m->activo ? '' : 'opacity-60' }}" x-data="{ vista: null }">
                @csrf @method('PUT')
                <label class="block cursor-pointer">
                    <img :src="vista || @js($m->imagen ? asset('uploads/'.$m->imagen) : '')" x-show="vista || @js((bool) $m->imagen)" class="aspect-square w-full rounded-lg object-cover" alt="">
                    <div x-show="!vista && !@js((bool) $m->imagen)" class="flex aspect-square w-full items-center justify-center rounded-lg bg-stone-100 text-4xl">🎁</div>
                    <input type="file" name="imagen" accept="image/*" class="sr-only" @change="vista = URL.createObjectURL($event.target.files[0])">
                </label>
                <input name="nombre" value="{{ $m->nombre }}" required class="font-medium">
                <select name="temporada_id"><option value="">Todo el año</option>
                    @foreach ($temporadas as $t)<option value="{{ $t->id }}" @selected($m->temporada_id === $t->id)>{{ $t->titulo }}</option>@endforeach</select>
                <input name="precio_base" type="number" step="0.01" min="0" value="{{ $m->precio_base }}" placeholder="Desde $">
                <textarea name="descripcion" rows="2" placeholder="Descripción">{{ $m->descripcion }}</textarea>
                <label class="flex items-center gap-2"><input type="checkbox" name="activo" value="1" @checked($m->activo)> Activo</label>
                <button class="w-full rounded-lg border py-1.5 hover:bg-stone-50">Guardar</button>
            </form>
        @endforeach

        <form method="POST" action="{{ route('panel.modelos.store') }}" enctype="multipart/form-data"
              class="space-y-2 rounded-xl border-2 border-dashed border-pink-300 bg-white p-3 text-sm" x-data="{ vista: null }">
            @csrf
            <div class="font-semibold">Nuevo modelo</div>
            <label class="block cursor-pointer">
                <img x-show="vista" :src="vista" class="aspect-square w-full rounded-lg object-cover" alt="">
                <div x-show="!vista" class="flex aspect-square w-full items-center justify-center rounded-lg bg-stone-100 text-stone-500">📷 Foto (opcional)</div>
                <input type="file" name="imagen" accept="image/*" class="sr-only" @change="vista = URL.createObjectURL($event.target.files[0])">
            </label>
            <input name="nombre" required placeholder="Ej. Arreglo de chocolates con globo">
            <select name="temporada_id"><option value="">Todo el año</option>
                @foreach ($temporadas as $t)<option value="{{ $t->id }}">{{ $t->titulo }}</option>@endforeach</select>
            <input name="precio_base" type="number" step="0.01" min="0" placeholder="Desde $ (opcional)">
            <textarea name="descripcion" rows="2" placeholder="Qué incluye"></textarea>
            <button class="w-full rounded-lg bg-pink-600 py-1.5 text-white">Agregar modelo</button>
        </form>
    </div>
</section>
@endsection
