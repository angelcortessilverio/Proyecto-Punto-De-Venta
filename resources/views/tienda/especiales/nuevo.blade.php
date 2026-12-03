@extends('layouts.tienda')
@section('titulo', 'Pedido especial')

@section('contenido')
<h1 class="text-2xl font-bold">🎁 Pedido especial</h1>
<p class="mt-1 text-stone-600">Arreglos de chocolates, dulceros, cajas para regalo y más, hechos a tu gusto. Elige un modelo o describe lo que quieres;
    te mandamos la cotización y lo confirmamos contigo. Se piden con al menos {{ \App\Models\PedidoEspecial::DIAS_MINIMOS }} días de anticipación.</p>

@if ($errors->any())
    <ul class="mt-4 list-inside list-disc rounded-lg bg-red-50 px-4 py-3 text-sm text-red-700">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
@endif

<form method="POST" action="{{ route('tienda.especiales.store') }}" enctype="multipart/form-data" class="mt-5 space-y-6" x-data="{ modelo: {{ old('modelo_id', $elegido) ?: 'null' }} }">
    @csrf
    <input type="hidden" name="modelo_id" :value="modelo ?? ''">

    <section>
        <h2 class="mb-3 font-semibold">1. ¿Qué te gustaría?</h2>
        <div class="grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-4">
            @foreach ($modelos as $m)
                <button type="button" @click="modelo = {{ $m->id }}"
                        class="overflow-hidden rounded-xl border-2 bg-white text-left shadow-sm transition"
                        :class="modelo === {{ $m->id }} ? 'border-[var(--primario)] ring-2 ring-[var(--primario)]' : 'border-transparent hover:border-stone-300'">
                    @if ($m->imagen)
                        <img src="{{ asset('uploads/'.$m->imagen) }}" alt="" class="aspect-square w-full object-cover">
                    @else
                        <div class="flex aspect-square w-full items-center justify-center bg-stone-100 text-5xl">🎁</div>
                    @endif
                    <div class="p-3">
                        <div class="font-semibold leading-tight">{{ $m->nombre }}</div>
                        @if ($m->temporada)<div class="text-xs text-[var(--primario)]">{{ $m->temporada->titulo }}</div>@endif
                        @if ($m->descripcion)<div class="mt-1 line-clamp-3 text-xs text-stone-500">{{ $m->descripcion }}</div>@endif
                        @if ($m->precio_base)<div class="mt-1 text-sm font-medium">Desde ${{ number_format($m->precio_base, 2) }}</div>@endif
                    </div>
                </button>
            @endforeach
            <button type="button" @click="modelo = null"
                    class="flex flex-col items-center justify-center rounded-xl border-2 border-dashed bg-white p-6 text-center shadow-sm"
                    :class="modelo === null ? 'border-[var(--primario)] ring-2 ring-[var(--primario)]' : 'border-stone-300 hover:border-stone-400'">
                <div class="text-4xl">✏️</div>
                <div class="mt-2 font-semibold">Otro / a mi gusto</div>
                <div class="text-xs text-stone-500">Descríbelo abajo</div>
            </button>
        </div>
    </section>

    <section class="grid gap-4 rounded-xl bg-white p-5 shadow-sm sm:grid-cols-2">
        <h2 class="font-semibold sm:col-span-2">2. Detalles</h2>
        <label class="block text-sm sm:col-span-2"><span x-text="modelo ? 'Personalización (colores, sabores, contenido…) — opcional' : 'Describe lo que quieres'"></span>
            <textarea name="descripcion" rows="3" :required="!modelo" placeholder="Ej. dulceros para 30 niños, bolsitas azules, sin dulces con chile">{{ old('descripcion') }}</textarea>
        </label>
        <label class="block text-sm">Cantidad<input type="number" name="cantidad" min="1" value="{{ old('cantidad', 1) }}" required></label>
        <label class="block text-sm">¿Para cuándo? (fecha y hora para recoger)
            <input type="datetime-local" name="fecha_entrega" min="{{ $minimo->format('Y-m-d\TH:i') }}" value="{{ old('fecha_entrega') }}" required></label>
        <label class="block text-sm sm:col-span-2">Dedicatoria o mensaje (opcional)<input name="dedicatoria" maxlength="255" value="{{ old('dedicatoria') }}" placeholder="Ej. Para mamá, con mucho cariño"></label>
        <label class="block text-sm sm:col-span-2">Notas (opcional)<textarea name="notas_cliente" rows="2">{{ old('notas_cliente') }}</textarea></label>
        @include('tienda.especiales._foto')
    </section>

    <div class="rounded-lg bg-amber-50 p-4 text-sm text-amber-900">
        <b>¿Cómo funciona?</b> 1) Envías tu solicitud. 2) La tienda la revisa y te manda la cotización con el anticipo necesario.
        3) La aceptas aquí o por el chat. 4) Dejas el anticipo en la tienda y empezamos a prepararlo. 5) Lo recoges en la fecha y liquidas el resto.
    </div>
    <button class="w-full rounded-lg bg-[var(--primario)] py-3 font-medium text-white hover:opacity-90 sm:w-auto sm:px-10">Enviar solicitud</button>
</form>
@endsection
