@extends('layouts.panel')
@section('titulo', 'Bitácora de cambios')

@php
    $acciones = ['crear' => ['Alta', 'text-green-700'], 'editar' => ['Cambio', 'text-blue-700'], 'borrar' => ['Baja', 'text-red-700']];
    $mostrar = function ($v) {
        if (is_null($v)) return '—';
        if (is_bool($v)) return $v ? 'sí' : 'no';
        return \Illuminate\Support\Str::limit(is_scalar($v) ? (string) $v : json_encode($v, JSON_UNESCAPED_UNICODE), 60);
    };
@endphp

@section('contenido')
<form class="mb-4 flex flex-wrap items-end gap-3 rounded-xl bg-white p-4 shadow-sm">
    <label class="text-sm">Tabla
        <select name="tabla" class="!w-48"><option value="">Todas</option>
            @foreach ($tablas as $t)<option @selected(request('tabla') === $t)>{{ $t }}</option>@endforeach
        </select>
    </label>
    <label class="text-sm">Usuario
        <select name="usuario" class="!w-48"><option value="">Todos</option>
            @foreach ($usuarios as $u)<option value="{{ $u->id }}" @selected(request('usuario') == $u->id)>{{ $u->nombre }}</option>@endforeach
        </select>
    </label>
    <label class="text-sm">Fecha <input type="date" name="fecha" value="{{ request('fecha') }}" class="!w-40"></label>
    <button class="rounded-lg border px-4 py-2">Filtrar</button>
</form>

<div class="overflow-x-auto rounded-xl bg-white shadow-sm">
    <table class="w-full text-sm">
        <thead class="bg-stone-50 text-left text-stone-500">
            <tr class="[&>th]:px-3 [&>th]:py-2"><th>Fecha</th><th>Quién</th><th>Acción</th><th>Tabla / registro</th><th>Detalle</th><th>IP</th></tr>
        </thead>
        <tbody class="divide-y divide-stone-100 align-top">
        @forelse ($registros as $r)
            @php [$texto, $color] = $acciones[$r->accion] ?? [$r->accion, '']; @endphp
            <tr class="[&>td]:px-3 [&>td]:py-2">
                <td class="whitespace-nowrap">{{ $r->fecha->format('d/m/Y H:i:s') }}</td>
                <td>{{ $r->usuario?->nombre ?? 'Cliente / sistema' }}</td>
                <td class="font-medium {{ $color }}">{{ $texto }}</td>
                <td class="font-mono text-xs">{{ $r->tabla }} #{{ $r->registro_id }}</td>
                <td class="text-xs">
                    @if ($r->accion === 'editar')
                        @foreach ($r->valores_despues ?? [] as $campo => $nuevo)
                            <div><b>{{ $campo }}</b>: <span class="text-stone-500 line-through">{{ $mostrar($r->valores_antes[$campo] ?? null) }}</span> → {{ $mostrar($nuevo) }}</div>
                        @endforeach
                    @else
                        @foreach (collect($r->valores_despues ?? $r->valores_antes ?? [])->except(['creado_en', 'modificado_en', 'creado_por', 'modificado_por'])->take(6) as $campo => $v)
                            <span class="mr-2"><b>{{ $campo }}</b>: {{ $mostrar($v) }}</span>
                        @endforeach
                    @endif
                </td>
                <td class="font-mono text-xs">{{ $r->ip ?? '—' }}</td>
            </tr>
        @empty
            <tr><td colspan="6" class="px-3 py-6 text-stone-500">Sin registros.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
<div class="mt-4">{{ $registros->links() }}</div>
@endsection
