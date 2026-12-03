{{-- Campos compartidos para crear / editar un artículo. Requiere $form, $art, $producto, $unidades, $v --}}
<label class="block text-sm">Unidad de medida
    <select name="unidad_medida_id" required>
        @foreach ($unidades as $u)
            <option value="{{ $u->id }}" @selected($v($form, 'unidad_medida_id', $art->unidad_medida_id) == $u->id)>{{ $u->nombre }}</option>
        @endforeach
    </select>
</label>
<div class="block text-sm sm:col-span-2" x-data>
    <label for="cb-{{ $form }}">Código de barras</label>
    <div class="flex gap-1">
        <input id="cb-{{ $form }}" x-ref="cb" name="codigo_barras" required data-scan maxlength="50" placeholder="Escanea aquí"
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
<label class="block text-sm">Contiene (para desempacar)
    <select name="contiene_articulo_id">
        <option value="">— Nada —</option>
        @foreach ($producto->articulos as $otro)
            @continue($otro->id === $art->id)
            <option value="{{ $otro->id }}" @selected($v($form, 'contiene_articulo_id', $art->contiene_articulo_id) == $otro->id)>{{ $otro->unidadMedida->nombre }}</option>
        @endforeach
    </select>
</label>
<label class="block text-sm">¿Cuántas?
    <input name="cantidad_contenida" type="number" step="0.001" min="0" placeholder="Ej. 12" value="{{ $v($form, 'cantidad_contenida', $art->cantidad_contenida !== null ? +$art->cantidad_contenida : null) }}">
</label>
