{{-- Campo de foto de referencia (lo usan la tienda y el panel). --}}
<div class="text-sm sm:col-span-2" x-data="{ vista: null, nombre: '' }">
    <span>Foto de referencia (opcional) — una imagen de lo que te gustaría</span>
    <label class="mt-1 flex cursor-pointer items-center gap-4 rounded-lg border-2 border-dashed border-stone-300 bg-stone-50 p-3 hover:border-pink-400"
           @dragover.prevent @drop.prevent="$refs.foto.files = $event.dataTransfer.files; const f = $event.dataTransfer.files[0]; if (f) { vista = URL.createObjectURL(f); nombre = f.name }">
        <img x-show="vista" :src="vista" class="h-24 w-24 rounded-lg object-cover" alt="">
        <div x-show="!vista" class="flex h-24 w-24 items-center justify-center rounded-lg bg-white text-3xl">📷</div>
        <div>
            <div class="font-medium text-pink-700" x-text="vista ? 'Cambiar foto' : 'Elegir o arrastrar una foto'"></div>
            <div class="text-xs text-stone-500" x-text="nombre || 'JPG o PNG, máximo 6 MB'"></div>
        </div>
        <input x-ref="foto" type="file" name="imagen_referencia" accept="image/*" class="sr-only"
               @change="const f = $event.target.files[0]; if (f) { vista = URL.createObjectURL(f); nombre = f.name }">
    </label>
</div>
