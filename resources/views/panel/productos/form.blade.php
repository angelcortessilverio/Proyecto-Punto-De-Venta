@extends('layouts.panel')
@section('titulo', $producto->exists ? 'Editar producto' : 'Nuevo producto')

@php
    // Repone lo capturado solo en el formulario que falló.
    $v = fn ($form, $campo, $defecto = null) => old('_form') === $form ? old($campo, $defecto) : $defecto;
@endphp

@section('contenido')
<a href="{{ route('panel.productos.index') }}" class="text-sm text-pink-700 hover:underline">← Productos</a>

<form method="POST" enctype="multipart/form-data"
      action="{{ $producto->exists ? route('panel.productos.update', $producto) : route('panel.productos.store') }}"
      class="mt-3 grid gap-4 rounded-xl bg-white p-5 shadow-sm md:grid-cols-3">
    @csrf
    @if ($producto->exists) @method('PUT') @endif
    <input type="hidden" name="_form" value="producto">
    @if (! $producto->exists && $codigoInicial)
        <input type="hidden" name="codigo" value="{{ $codigoInicial }}">
    @endif

    <div class="space-y-3 md:col-span-2">
        <label class="block">
            <span class="text-sm font-medium">Nombre del producto</span>
            <input name="nombre" value="{{ old('nombre', $producto->nombre) }}" required autofocus placeholder="Ej. Paleta Payaso">
        </label>
        <div class="grid gap-3 sm:grid-cols-2">
            <div class="block">
                <span class="text-sm font-medium">Categoría</span>
                <x-combo name="categoria_id" :valor="old('categoria_id', $producto->categoria_id)" vacio="— Sin categoría —"
                         :opciones="$categorias->map(fn ($c) => ['id' => $c->id, 'texto' => ($c->padre ? $c->padre->nombre.' › ' : '').$c->nombre])"
                         :crear="route('panel.opciones.categoria')" placeholder="Busca o crea: Dulces, Enlatados…" />
            </div>
            <div class="block">
                <span class="text-sm font-medium">Marca</span>
                <x-combo name="marca_id" :valor="old('marca_id', $producto->marca_id)" vacio="— Sin marca —"
                         :opciones="\App\Models\Marca::where('activo', true)->orderBy('nombre')->get()->map(fn ($m) => ['id' => $m->id, 'texto' => $m->nombre])"
                         :crear="route('panel.opciones.marca')" placeholder="Busca o crea: Vero, Ricolino…" />
            </div>
        </div>
        <label class="block">
            <span class="text-sm font-medium">Temporada (opcional)</span>
            <select name="temporada_id">
                <option value="">— Todo el año —</option>
                @foreach (\App\Models\Temporada::orderBy('nombre')->get() as $t)
                    <option value="{{ $t->id }}" @selected(old('temporada_id', $producto->temporada_id) == $t->id)>{{ $t->titulo }} · {{ $t->rango }}</option>
                @endforeach
            </select>
            <span class="text-xs text-stone-500">Si tiene temporada, en la tienda solo se ve mientras la temporada esté visible. En mostrador siempre se puede vender.</span>
        </label>
        <label class="block">
            <span class="text-sm font-medium">Descripción (se muestra en la tienda)</span>
            <textarea name="descripcion" rows="3">{{ old('descripcion', $producto->descripcion) }}</textarea>
        </label>
        <div class="flex flex-wrap gap-6 text-sm">
            <input type="hidden" name="visible_tienda" value="0">
            <label class="flex items-center gap-2"><input type="checkbox" name="visible_tienda" value="1" @checked(old('visible_tienda', $producto->visible_tienda))> Visible en la tienda en línea</label>
            <input type="hidden" name="activo" value="0">
            <label class="flex items-center gap-2"><input type="checkbox" name="activo" value="1" @checked(old('activo', $producto->activo))> Activo</label>
        </div>
    </div>

    <div class="space-y-2"
         x-data="{ vista: @js($producto->imagen ? asset('uploads/'.$producto->imagen) : null), nombre: '', arrastrando: false,
                   elegir(f) { if (!f) return; this.nombre = f.name; this.vista = URL.createObjectURL(f); } }">
        <span class="text-sm font-medium">Imagen</span>
        <label class="group relative flex aspect-square w-full cursor-pointer items-center justify-center overflow-hidden rounded-lg border-2 border-dashed transition"
               :class="arrastrando ? 'border-pink-500 bg-pink-50' : 'border-stone-300 bg-stone-50 hover:border-pink-400'"
               @dragover.prevent="arrastrando = true" @dragleave.prevent="arrastrando = false"
               @drop.prevent="arrastrando = false; $refs.archivo.files = $event.dataTransfer.files; elegir($event.dataTransfer.files[0])">
            <img x-show="vista" :src="vista" alt="" class="absolute inset-0 h-full w-full object-cover">
            <div x-show="!vista" class="text-center text-stone-500">
                <div class="text-5xl">📷</div>
                <div class="mt-2 text-sm">Haz clic o arrastra una foto aquí</div>
            </div>
            <div x-show="vista" class="absolute inset-x-0 bottom-0 bg-black/50 py-2 text-center text-sm text-white opacity-0 transition group-hover:opacity-100">Cambiar foto</div>
            <input x-ref="archivo" type="file" name="imagen" accept="image/*" class="sr-only" @change="elegir($event.target.files[0])">
        </label>
        <button type="button" @click="$refs.archivo.click()"
                class="w-full rounded-lg border border-pink-300 bg-pink-50 py-2 text-sm font-medium text-pink-700 hover:bg-pink-100"
                x-text="vista ? '📷 Cambiar foto' : '📷 Subir foto'"></button>
        <p x-show="nombre" class="truncate text-xs text-stone-500">Seleccionada: <span x-text="nombre"></span> (se guarda al dar clic en el botón de guardar)</p>
        @if ($producto->exists)
            <p class="text-xs text-stone-500">Alta: {{ $producto->fecha_alta?->format('d/m/Y') }}</p>
        @endif
    </div>

    <div class="flex gap-2 md:col-span-3">
        <button class="rounded-lg bg-pink-600 px-4 py-2 text-white hover:bg-pink-700">{{ $producto->exists ? 'Guardar cambios' : 'Crear producto' }}</button>
    </div>
</form>

@if ($producto->exists)
    @if (auth()->user()->tieneNivel(\App\Models\Rol::DUENO))
    <form method="POST" action="{{ route('panel.productos.destroy', $producto) }}" class="mt-2 text-right"
          onsubmit="return confirm('¿Borrar este producto? Si ya tiene movimientos solo se desactiva.')">
        @csrf @method('DELETE')
        <button class="text-sm text-red-600 hover:underline">Borrar producto</button>
    </form>
    @endif

    <section class="mt-6 rounded-xl bg-white p-5 shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="font-semibold">Artículos: formas de vender este producto</h2>
            @if ($producto->articulos->isNotEmpty())
                <a href="{{ route('panel.etiquetas', ['articulos' => $producto->articulos->pluck('id')->all()]) }}"
                   class="rounded-lg border border-pink-200 px-3 py-1.5 text-sm text-pink-700 hover:bg-pink-50">🏷 Imprimir etiquetas</a>
            @endif
        </div>
        <p class="text-sm text-stone-500">Cada artículo tiene su propio código de barras, precio y stock. El stock se mueve con entradas y ventas, no aquí.</p>

        <div class="mt-4 overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="text-left text-stone-500">
                <tr class="[&>th]:px-3"><th class="py-1">UM</th><th>Código de barras</th><th class="text-right">Precio</th><th class="text-right">Costo</th><th class="text-right">Stock</th><th class="text-right">Apartado</th><th class="text-right">Stock mín.</th><th>Contiene</th><th>Últ. compra</th><th></th></tr>
            </thead>
            @forelse ($producto->articulos as $a)
            <tbody x-data="{ editando: {{ old('_form') === 'a'.$a->id || old('_form') === 'm'.$a->id || session('abrir') == $a->id ? 'true' : 'false' }} }" class="border-t border-stone-100">
                <tr class="[&>td]:px-3 {{ $a->activo ? '' : 'text-stone-400 line-through' }}">
                    <td class="py-2 font-medium">{{ $a->unidadMedida->nombre }}@if ($a->solo_en_linea) <span class="block text-[11px] font-normal text-blue-700">🌐 solo en línea{{ $producto->visible_tienda ? '' : ' (¡el producto no está visible en la tienda!)' }}</span>@endif</td>
                    <td class="font-mono text-xs">{{ $a->codigo_barras }}</td>
                    <td class="text-right">${{ number_format($a->precio, 2) }}
                        @foreach ($a->preciosMayoreo as $m)
                            <div class="whitespace-nowrap text-xs text-green-700">{{ $m->es_paquete ? +$m->cantidad_minima.' por $'.number_format($m->precio, 2) : 'desde '.+$m->cantidad_minima.': $'.number_format($m->precio, 2) }}</div>
                        @endforeach
                    </td>
                    <td class="text-right">${{ number_format($a->costo, 2) }}</td>
                    <td class="text-right font-medium">{{ +$a->stock }}</td>
                    <td class="text-right">{{ +$a->stock_apartado }}</td>
                    <td class="text-right">{{ +$a->stock_minimo }}</td>
                    <td>{{ $a->contenidoLista() ?? '—' }}@if ($a->contiene_articulo_id) <span class="block text-[11px] text-green-700">se puede desempacar</span>@endif</td>
                    <td>{{ $a->fecha_ultima_compra?->format('d/m/Y') ?? '—' }}</td>
                    <td class="text-right"><button type="button" class="text-pink-700 hover:underline" @click="editando = !editando">Editar</button></td>
                </tr>
                <tr x-show="editando" x-cloak>
                    <td colspan="10" class="bg-stone-50 p-3">
                        <form method="POST" action="{{ route('panel.articulos.update', $a) }}" class="grid gap-3 sm:grid-cols-4 lg:grid-cols-8">
                            @csrf @method('PUT')
                            <input type="hidden" name="_form" value="a{{ $a->id }}">
                            @include('panel.productos._campos_articulo', ['form' => 'a'.$a->id, 'art' => $a])
                            <label class="flex items-center gap-2 text-sm"><input type="hidden" name="activo" value="0"><input type="checkbox" name="activo" value="1" @checked($v('a'.$a->id, 'activo', $a->activo))> Activo</label>
                            <div class="flex items-end gap-2 sm:col-span-4 lg:col-span-8">
                                <button class="rounded-lg bg-pink-600 px-3 py-1.5 text-white">Guardar</button>
                                <button type="button" class="rounded-lg border px-3 py-1.5" @click="editando = false">Cancelar</button>
                            </div>
                        </form>
                        {{-- Precios de mayoreo --}}
                        <div class="mt-4 rounded-lg border border-green-200 bg-white p-3">
                            <div class="text-sm font-medium text-green-800">Mayoreo y ofertas «N por $X» ({{ $a->unidadMedida->nombre }}, precio normal ${{ number_format($a->precio, 2) }})</div>
                            <div class="mt-2 flex flex-wrap gap-2">
                                @forelse ($a->preciosMayoreo as $m)
                                    <form method="POST" action="{{ route('panel.mayoreo.destroy', $m) }}" class="flex items-center gap-2 rounded-full bg-green-50 py-1 pl-3 pr-1 text-sm text-green-900">
                                        @csrf @method('DELETE')
                                        @if ($m->es_paquete)<b>{{ +$m->cantidad_minima }} por ${{ number_format($m->precio, 2) }}</b> (oferta)@else Desde {{ +$m->cantidad_minima }} → <b>${{ number_format($m->precio, 2) }}</b> c/u @endif
                                        <button class="h-6 w-6 rounded-full text-red-600 hover:bg-red-50" title="Quitar">×</button>
                                    </form>
                                @empty
                                    <span class="text-sm text-stone-500">Sin mayoreo ni ofertas.</span>
                                @endforelse
                            </div>
                            <form method="POST" action="{{ route('panel.mayoreo.store', $a) }}" class="mt-3 flex flex-wrap items-end gap-2 text-sm"
                                  x-data="{ tipo: @js(old('_form') === 'm'.$a->id ? old('tipo', 'escalon') : 'escalon') }">
                                @csrf
                                <input type="hidden" name="_form" value="m{{ $a->id }}">
                                <label>Tipo
                                    <select name="tipo" x-model="tipo" class="!w-56">
                                        <option value="escalon">Precio por pieza desde N</option>
                                        <option value="paquete">Oferta: N piezas por $X</option>
                                    </select>
                                </label>
                                <label><span x-text="tipo === 'paquete' ? 'Piezas del paquete (N)' : 'Desde (cantidad)'"></span><input name="cantidad_minima" type="number" :step="tipo === 'paquete' ? 1 : 0.001" min="2" required class="!w-28" value="{{ old('_form') === 'm'.$a->id ? old('cantidad_minima') : '' }}"></label>
                                <label><span x-text="tipo === 'paquete' ? 'Precio del paquete ($)' : 'Precio c/u'"></span><input name="precio" type="number" step="0.01" min="0" required class="!w-28" value="{{ old('_form') === 'm'.$a->id ? old('precio') : '' }}"></label>
                                <button class="rounded-lg border border-green-300 px-3 py-2 text-green-800 hover:bg-green-50" x-text="tipo === 'paquete' ? '+ Agregar oferta' : '+ Agregar escalón'"></button>
                                <p x-show="tipo === 'paquete'" x-cloak class="basis-full text-xs text-stone-500">Ej.: 3 piezas por $5. Al cobrar, cada grupo de 3 sale en $5 y las que sobren a precio normal (3 → $5 · 4 → $5 + 1 · 6 → $10).</p>
                            </form>
                        </div>

                        <form method="POST" action="{{ route('panel.articulos.destroy', $a) }}" class="mt-2" onsubmit="return confirm('¿Borrar este artículo? Si ya tiene movimientos solo se desactiva.')">
                            @csrf @method('DELETE')
                            <button class="text-sm text-red-600 hover:underline">Borrar artículo</button>
                        </form>
                    </td>
                </tr>
            </tbody>
            @empty
            <tbody><tr><td colspan="10" class="py-3 text-amber-700">Este producto aún no tiene artículos. Agrega al menos uno (por ejemplo, Pieza).</td></tr></tbody>
            @endforelse
        </table>
        </div>

        <form id="agregar-articulo" method="POST" action="{{ route('panel.articulos.store', $producto) }}" class="mt-5 grid scroll-mt-4 gap-3 border-t border-stone-200 pt-4 sm:grid-cols-4 lg:grid-cols-8">
            @csrf
            <input type="hidden" name="_form" value="nuevo">
            <h3 class="font-medium sm:col-span-4 lg:col-span-8">Agregar artículo</h3>
            @include('panel.productos._campos_articulo', ['form' => 'nuevo', 'art' => new \App\Models\Articulo(['codigo_barras' => $codigoInicial])])
            <label class="block text-sm">Stock inicial
                <input name="stock_inicial" type="number" step="0.001" min="0" value="{{ $v('nuevo', 'stock_inicial', 0) }}">
            </label>
            <div class="flex flex-wrap items-end gap-3 sm:col-span-4 lg:col-span-8">
                <button class="rounded-lg bg-pink-600 px-4 py-2 text-white hover:bg-pink-700">Agregar artículo</button>
                <a href="{{ route('panel.productos.create', array_filter(['categoria_id' => $producto->categoria_id, 'marca_id' => $producto->marca_id, 'temporada_id' => $producto->temporada_id])) }}"
                   class="rounded-lg border border-stone-300 px-4 py-2 text-stone-700 hover:bg-stone-50">Listo, registrar otro producto →</a>
            </div>
        </form>
    </section>
    <script>
        // Al volver de agregar un artículo, el cursor queda en el formulario limpio para capturar el siguiente.
        if (location.hash === '#agregar-articulo') {
            const f = document.getElementById('agregar-articulo');
            f?.querySelector('select[name=unidad_medida_id]')?.focus({ preventScroll: true });
        }
    </script>
@endif
@endsection
