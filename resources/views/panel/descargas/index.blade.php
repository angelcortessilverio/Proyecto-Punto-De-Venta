@extends('layouts.panel')
@section('titulo', 'Aplicación de escritorio')

@section('contenido')
<div class="grid gap-6 lg:grid-cols-2">
    <section class="space-y-4 rounded-xl bg-white p-6 shadow-sm">
        <h2 class="font-semibold">Instalador para la computadora de la tienda</h2>
        <p class="text-sm text-stone-600">Versión de escritorio: funciona sin internet para vender, imprimir tickets y llevar el inventario; cuando hay internet se sincroniza con esta web.</p>

        @if ($instalador)
            <div class="rounded-lg border border-stone-200 bg-stone-50 p-4 text-sm">
                <div class="font-mono font-medium">{{ $instalador['nombre'] }}</div>
                <div class="mt-1 text-stone-500">Versión {{ $instalador['version'] }} · {{ $instalador['mb'] }} MB · subido el {{ $instalador['fecha']->format('d/m/Y H:i') }}</div>
            </div>
            <a href="{{ route('panel.descargas.escritorio') }}" class="inline-flex items-center gap-2 rounded-lg bg-pink-600 px-5 py-2.5 font-medium text-white hover:bg-pink-700">⬇ Descargar instalador</a>
        @else
            <div class="rounded-lg border border-amber-300 bg-amber-50 p-4 text-sm text-amber-800">Todavía no hay un instalador subido.
                @if (auth()->user()->tieneNivel(4)) Súbelo con el formulario de abajo. @else Pídele al administrador que lo suba. @endif</div>
        @endif

        <div class="space-y-1 pt-2 text-sm text-stone-600">
            <h3 class="font-medium text-stone-800">Cómo instalarlo</h3>
            <ol class="list-decimal space-y-1 pl-5">
                <li>Descomprime el archivo en <b>C:\ElOferton</b> (que queden ahí las carpetas <i>escritorio</i> y <i>app</i>).</li>
                <li>Doble clic a <b>escritorio\Instalar.bat</b>: crea el acceso directo «El Oferton» en el escritorio.</li>
                <li>Ábrelo. La primera vez muestra el usuario <b>admin</b> y su contraseña; guárdala.</li>
                <li>Para sincronizar con la web, agrega <i>sync_url</i> y <i>sync_token</i> en <b>%APPDATA%\ElOferton\config.json</b>.</li>
            </ol>
            <p class="text-xs text-stone-500">Requisitos: Windows 10 u 11 (64 bits) y Microsoft Edge. No hace falta instalar PHP, MySQL ni nada más.</p>
        </div>
    </section>

    @if (auth()->user()->tieneNivel(4))
        <form method="POST" action="{{ route('panel.descargas.subir') }}" enctype="multipart/form-data" class="space-y-4 rounded-xl bg-white p-6 shadow-sm">
            @csrf
            <h2 class="font-semibold">Subir una versión nueva</h2>
            <p class="text-sm text-stone-600">Genera el paquete con <b>escritorio\Construir-paquete.bat</b> y sube aquí el archivo <b>El-Oferton-completo-vX.Y.Z.zip</b>. Reemplaza al anterior.</p>
            <label class="block text-sm">Archivo del instalador (.zip, máx. 300 MB)
                <input type="file" name="instalador" accept=".zip" required>
            </label>
            @error('instalador') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
            <button class="rounded-lg bg-stone-800 px-5 py-2.5 font-medium text-white hover:bg-stone-900">Subir instalador</button>
            <p class="text-xs text-stone-500">Solo el administrador ve este formulario. El archivo se guarda en un disco privado y solo se puede bajar con sesión iniciada en el panel.</p>
        </form>
    @endif
</div>
@endsection
