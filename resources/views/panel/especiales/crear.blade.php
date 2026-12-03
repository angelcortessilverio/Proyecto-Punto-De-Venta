@extends('layouts.panel')
@section('titulo', 'Nuevo pedido especial')

@section('contenido')
<a href="{{ route('panel.especiales.index') }}" class="text-sm text-pink-700 hover:underline">← Pedidos especiales</a>
<form method="POST" action="{{ route('panel.especiales.store') }}" enctype="multipart/form-data" class="mt-3 grid max-w-3xl gap-4 rounded-xl bg-white p-6 text-sm shadow-sm sm:grid-cols-2">
    @csrf
    <p class="text-stone-500 sm:col-span-2">Para clientes que piden en el local o por teléfono. Después de guardarlo lo cotizas y registras el anticipo.</p>
    <label>Nombre del cliente<input name="contacto_nombre" value="{{ old('contacto_nombre') }}" required autofocus></label>
    <label>Teléfono<input name="contacto_telefono" value="{{ old('contacto_telefono') }}" required></label>
    <label>Modelo del catálogo (opcional)
        <select name="modelo_id">
            <option value="">— Pedido libre —</option>
            @foreach ($modelos as $m)
                <option value="{{ $m->id }}" @selected(old('modelo_id') == $m->id)>{{ $m->nombre }}{{ $m->temporada ? ' ('.$m->temporada->nombre.')' : '' }}{{ $m->precio_base ? ' · desde $'.number_format($m->precio_base, 2) : '' }}</option>
            @endforeach
        </select>
    </label>
    <label>Temporada (opcional)
        <select name="temporada_id"><option value="">—</option>
            @foreach ($temporadas as $t)<option value="{{ $t->id }}" @selected(old('temporada_id') == $t->id)>{{ $t->titulo }}</option>@endforeach</select>
    </label>
    <label class="sm:col-span-2">¿Qué quiere? (detalle, colores, contenido…)
        <textarea name="descripcion" rows="3" required>{{ old('descripcion') }}</textarea></label>
    <label>Cantidad<input type="number" name="cantidad" min="1" value="{{ old('cantidad', 1) }}" required></label>
    <label>Fecha y hora de entrega<input type="datetime-local" name="fecha_entrega" value="{{ old('fecha_entrega') }}" required></label>
    <label class="sm:col-span-2">Dedicatoria / mensaje (opcional)<input name="dedicatoria" value="{{ old('dedicatoria') }}" maxlength="255"></label>
    <label class="sm:col-span-2">Notas (opcional)<textarea name="notas_cliente" rows="2">{{ old('notas_cliente') }}</textarea></label>
    @include('tienda.especiales._foto')
    <div class="sm:col-span-2"><button class="rounded-lg bg-pink-600 px-5 py-2.5 font-medium text-white hover:bg-pink-700">Registrar pedido</button></div>
</form>
@endsection
