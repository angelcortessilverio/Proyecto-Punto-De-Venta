{{-- Campos compartidos para crear / editar un artículo. Requiere $form, $art, $producto, $unidades, $v --}}
@php
    $umActual = (string) $v($form, 'unidad_medida_id', $art->unidad_medida_id);
    $contieneUm = (string) $v($form, 'contiene_unidad_id', $art->contiene?->unidad_medida_id);
    $usadas = $producto->articulos->pluck('unidad_medida_id')->map(fn ($i) => (int) $i)->all();   // presentaciones que ya tiene el producto
@endphp
<div x-data="{ um: @js($umActual), cont: @js($contieneUm) }" class="contents">
    <label class="block text-sm sm:col-span-2">Unidad de medida
        <select name="unidad_medida_id" x-model="um" required>
            @if ($umActual === '')<option value="" disabled>Elige una unidad…</option>@endif
            @foreach ($unidades as $u)
                @php $ya = in_array($u->id, $usadas, true) && (int) $u->id !== (int) $art->unidad_medida_id; @endphp
                <option value="{{ $u->id }}" @disabled($ya)>{{ $u->nombre }}{{ $ya ? ' (ya está agregada)' : '' }}</option>
            @endforeach
            <option value="__nueva">➕ Nueva unidad de medida…</option>
        </select>
    </label>

    {{-- Si la unidad no existe se registra aquí mismo --}}
    <div x-show="um === '__nueva'" x-cloak class="grid gap-3 rounded-lg border border-pink-200 bg-pink-50 p-3 sm:col-span-4 sm:grid-cols-2 lg:col-span-8">
        <label class="block text-sm">Nombre de la nueva unidad
            <input name="unidad_nueva_nombre" maxlength="50" placeholder="Ej. Docena" value="{{ $v($form, 'unidad_nueva_nombre') }}" :required="um === '__nueva'">
        </label>
        <label class="block text-sm">Abreviatura
            <input name="unidad_nueva_abreviatura" maxlength="10" placeholder="Ej. DOC" value="{{ $v($form, 'unidad_nueva_abreviatura') }}" :required="um === '__nueva'">
        </label>
    </div>

    <div class="block text-sm sm:col-span-2" x-data>
        <label for="cb-{{ $form }}">Código de barras</label>
        <div class="flex gap-1">
            <input id="cb-{{ $form }}" x-ref="cb" name="codigo_barras" data-scan maxlength="50" placeholder="Escanea o déjalo vacío: se genera uno"
                   value="{{ $v($form, 'codigo_barras', $art->codigo_barras) }}" class="font-mono">
            <button type="button" title="Generar un código interno para dulces sin código de fábrica"
                    class="mt-1 whitespace-nowrap rounded-lg border border-stone-300 px-2 text-xs hover:bg-stone-50"
                    @click="fetch(@js(route('panel.codigo.interno')), { headers: { Accept: 'application/json' } }).then(r => r.json()).then(d => $refs.cb.value = d.codigo)">Generar</button>
        </div>
    </div>
    <label class="block text-sm">Precio venta
        <input name="precio" type="number" step="0.01" min="0" required value="{{ $v($form, 'precio', $art->precio) }}">
    </label>
    <label class="block text-sm">Costo
        <input name="costo" type="number" step="0.01" min="0" value="{{ $v($form, 'costo', $art->costo) }}">
    </label>
    <label class="block text-sm">Stock mínimo
        <input name="stock_minimo" type="number" step="0.001" min="0" value="{{ $v($form, 'stock_minimo', $art->stock_minimo !== null ? +$art->stock_minimo : 0) }}">
    </label>
    <label class="block text-sm sm:col-span-2">Contiene (para desempacar)
        <select name="contiene_unidad_id" x-model="cont">
            <option value="">— Nada —</option>
            @foreach ($unidades as $u)
                <option value="{{ $u->id }}" :disabled="um === '{{ $u->id }}'">{{ $u->nombre }}{{ in_array($u->id, $usadas, true) ? '' : ' (se crea sola)' }}</option>
            @endforeach
            <option value="__nueva">➕ Nueva unidad de medida…</option>
        </select>
    </label>
    <label class="block text-sm">¿Cuántas?
        <input name="cantidad_contenida" type="number" step="0.001" min="0" placeholder="Ej. 12" :required="cont !== ''"
               value="{{ $v($form, 'cantidad_contenida', $art->cantidad_contenida !== null ? +$art->cantidad_contenida : null) }}">
    </label>
    <div x-show="cont === '__nueva'" x-cloak class="grid gap-3 rounded-lg border border-pink-200 bg-pink-50 p-3 sm:col-span-4 sm:grid-cols-2 lg:col-span-8">
        <label class="block text-sm">Nombre de la nueva unidad contenida
            <input name="contiene_nueva_nombre" maxlength="50" placeholder="Ej. Bolsita" value="{{ $v($form, 'contiene_nueva_nombre') }}" :required="cont === '__nueva'">
        </label>
        <label class="block text-sm">Abreviatura
            <input name="contiene_nueva_abreviatura" maxlength="10" placeholder="Ej. BOL" value="{{ $v($form, 'contiene_nueva_abreviatura') }}" :required="cont === '__nueva'">
        </label>
    </div>
    <p x-show="cont !== ''" x-cloak class="text-xs text-stone-500 sm:col-span-4 lg:col-span-8">
        Si ese artículo todavía no existe en este producto, se crea solo: con código de barras automático y un precio y costo proporcionales
        (precio de este artículo ÷ cuántas contiene). Ajústalos después si hace falta.
    </p>
</div>
