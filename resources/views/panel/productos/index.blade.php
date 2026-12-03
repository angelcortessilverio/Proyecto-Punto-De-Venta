@extends('layouts.panel')
@section('titulo', 'Productos')

@section('contenido')
<div class="mb-4 flex flex-col gap-3 rounded-xl bg-white p-4 shadow-sm md:flex-row md:items-center">
    <form method="GET" class="flex flex-1 flex-col gap-3 sm:flex-row sm:items-center">
        <input name="q" value="{{ $q }}" data-scan data-scan-submit autofocus placeholder="Buscar por nombre o escanear código…"
               class="!mt-0 sm:flex-1">
        <select name="categoria" class="!mt-0 sm:!w-56" onchange="this.form.submit()">
            <option value="">Todas las categorías</option>
            @foreach ($categorias as $c)
                <option value="{{ $c->id }}" @selected(request('categoria') == $c->id)>{{ $c->padre ? $c->padre->nombre.' › ' : '' }}{{ $c->nombre }}</option>
            @endforeach
        </select>
        <button class="rounded-lg border border-stone-300 px-4 py-2 hover:bg-stone-50">Buscar</button>
    </form>
    <a href="{{ route('panel.productos.create') }}" class="whitespace-nowrap rounded-lg bg-pink-600 px-4 py-2 text-center text-white hover:bg-pink-700">+ Nuevo producto</a>
</div>

<div class="space-y-3">
@forelse ($productos as $p)
    <div class="overflow-hidden rounded-xl bg-white shadow-sm {{ $p->activo ? '' : 'opacity-60' }}">
        <div class="flex flex-wrap items-center gap-3 border-b border-stone-100 px-4 py-3">
            @if ($p->imagen)
                <img src="{{ asset('uploads/'.$p->imagen) }}" alt="" class="h-12 w-12 rounded-lg object-cover">
            @else
                <div class="flex h-12 w-12 items-center justify-center rounded-lg bg-stone-100 text-xl">🍬</div>
            @endif
            <div class="min-w-0 flex-1">
                <div class="font-semibold">{{ $p->nombre }}</div>
                <div class="text-sm text-stone-500">
                    {{ $p->categoria ? ($p->categoria->padre ? $p->categoria->padre->nombre.' › ' : '').$p->categoria->nombre : 'Sin categoría' }}{{ $p->marca ? ' · '.$p->marca->nombre : '' }}{{ $p->temporada ? ' · '.$p->temporada->titulo : '' }}
                </div>
            </div>
            <div class="flex flex-wrap items-center gap-2 text-xs">
                <span class="rounded-full px-2 py-1 {{ $p->visible_tienda ? 'bg-green-100 text-green-800' : 'bg-stone-100 text-stone-600' }}">
                    {{ $p->visible_tienda ? 'Visible en tienda' : 'Oculto en tienda' }}
                </span>
                @unless ($p->activo)<span class="rounded-full bg-stone-200 px-2 py-1 text-stone-700">Inactivo</span>@endunless
            </div>
            <a href="{{ route('panel.productos.edit', $p) }}" class="rounded-lg border border-pink-200 px-3 py-1.5 text-sm text-pink-700 hover:bg-pink-50">Editar</a>
        </div>

        @if ($p->articulos->isEmpty())
            <div class="px-4 py-3 text-sm text-amber-700">Sin artículos: agrega al menos uno (por ejemplo, Pieza) para poder venderlo.</div>
        @else
            <div class="overflow-x-auto"><table class="w-full text-sm">
                <thead class="bg-stone-50 text-left text-xs uppercase tracking-wide text-stone-500">
                    <tr class="[&>th]:px-3 [&>th]:py-1.5 sm:[&>th]:px-4">
                        <th>Unidad</th><th>Código</th><th class="text-right">Precio</th><th class="text-right">Stock</th><th class="hidden text-right sm:table-cell">Apartado</th><th class="text-right">Disp.</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-stone-100">
                @foreach ($p->articulos as $a)
                    @php $bajo = $a->stock <= $a->stock_minimo; @endphp
                    <tr class="[&>td]:px-3 [&>td]:py-2 sm:[&>td]:px-4 {{ $a->activo ? '' : 'text-stone-400 line-through' }}">
                        <td class="font-medium">{{ $a->unidadMedida->nombre }}</td>
                        <td class="font-mono text-xs">{{ $a->codigo_barras }}</td>
                        <td class="text-right">${{ number_format($a->precio, 2) }}</td>
                        <td class="text-right {{ $bajo ? 'font-semibold text-red-600' : '' }}">{{ +$a->stock }}{{ $bajo ? ' ⚠' : '' }}</td>
                        <td class="hidden text-right text-stone-500 sm:table-cell">{{ +$a->stock_apartado }}</td>
                        <td class="text-right font-medium">{{ +$a->stock_disponible }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table></div>
        @endif
    </div>
@empty
    <div class="rounded-xl bg-white px-4 py-6 text-stone-500 shadow-sm">No hay productos{{ $q ? ' que coincidan' : ' todavía' }}.</div>
@endforelse
</div>
<div class="mt-4">{{ $productos->links() }}</div>
@endsection
