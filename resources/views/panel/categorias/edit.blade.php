@extends('layouts.panel')
@section('titulo', 'Editar categoría')

@section('contenido')
<form method="POST" action="{{ route('panel.categorias.update', $categoria) }}" class="max-w-md space-y-3 rounded-xl bg-white p-5 shadow-sm">
    @csrf @method('PUT')
    <label class="block">
        <span class="text-sm">Nombre</span>
        <input name="nombre" value="{{ old('nombre', $categoria->nombre) }}" required class="mt-1 w-full rounded-lg border-stone-300">
    </label>
    <label class="block">
        <span class="text-sm">Dentro de</span>
        <select name="padre_id" class="mt-1 w-full rounded-lg border-stone-300">
            <option value="">— Categoría principal —</option>
            @foreach ($principales as $p)
                <option value="{{ $p->id }}" @selected(old('padre_id', $categoria->padre_id) == $p->id)>{{ $p->nombre }}</option>
            @endforeach
        </select>
    </label>
    <input type="hidden" name="activo" value="0">
    <label class="flex items-center gap-2 text-sm">
        <input type="checkbox" name="activo" value="1" @checked(old('activo', $categoria->activo)) class="rounded"> Activa
    </label>
    <div class="flex gap-2">
        <button class="rounded-lg bg-pink-600 px-4 py-2 text-white hover:bg-pink-700">Guardar</button>
        <a href="{{ route('panel.categorias.index') }}" class="rounded-lg border border-stone-300 px-4 py-2">Cancelar</a>
    </div>
</form>
@endsection
