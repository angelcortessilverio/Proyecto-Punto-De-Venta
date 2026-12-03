{{-- Desglose renglón por renglón. Requiere $detalle, $dinero, $rango --}}
<section class="mt-6 rounded-xl bg-white shadow-sm">
    <div class="flex flex-wrap items-center justify-between gap-2 px-5 pt-4">
        <div>
            <h2 class="font-semibold">Desglose de ventas</h2>
            <p class="text-xs text-stone-500">Cada artículo vendido, de lo más reciente a lo más antiguo.
                {{ $detalle->count() >= 300 ? 'En pantalla se ven los últimos 300; el Excel trae todo el periodo.' : '' }}</p>
        </div>
        <a href="{{ route('panel.reportes', $rango + ['exportar' => 'detalle']) }}"
           class="rounded-lg border border-pink-200 px-3 py-1.5 text-sm text-pink-700 hover:bg-pink-50">⬇ Excel del desglose</a>
    </div>
    <div class="mt-2 max-h-[32rem] overflow-auto">
        <table class="w-full whitespace-nowrap text-sm">
            <thead class="sticky top-0 bg-stone-50 text-left text-stone-500">
                <tr class="[&>th]:px-3 [&>th]:py-2">
                    <th>Fecha</th><th>Venta</th><th>Pedido</th><th>Entregó / cobró</th><th>Producto</th><th>UM</th>
                    <th class="text-right">Cant.</th><th class="text-right">Precio u.</th><th class="text-right">Costo u.</th>
                    <th class="text-right">Importe</th><th class="text-right">Utilidad</th><th class="text-right">Margen</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-stone-100">
            @forelse ($detalle as $r)
                <tr class="[&>td]:px-3 [&>td]:py-1.5">
                    <td>{{ \Carbon\Carbon::parse($r->fecha)->format('d/m H:i') }}</td>
                    <td class="font-mono text-xs">{{ $r->folio_venta }}</td>
                    <td class="font-mono text-xs">{{ $r->folio_pedido ?? '—' }}</td>
                    <td>{{ $r->entrego }}
                        @if ($r->surtio && $r->surtio !== $r->entrego)<div class="text-[11px] text-stone-500">surtió {{ $r->surtio }}</div>@endif
                    </td>
                    <td>{{ $r->producto }}</td>
                    <td>{{ $r->um }}</td>
                    <td class="text-right">{{ +$r->cantidad }}</td>
                    <td class="text-right">{{ $dinero($r->precio_unitario) }}</td>
                    <td class="text-right text-stone-500">{{ $dinero($r->costo_unitario) }}</td>
                    <td class="text-right font-medium">{{ $dinero($r->subtotal) }}</td>
                    <td class="text-right {{ $r->utilidad < 0 ? 'text-red-600' : 'text-green-700' }}">{{ $dinero($r->utilidad) }}</td>
                    <td class="text-right">{{ $r->margen }}%</td>
                </tr>
            @empty
                <tr><td colspan="12" class="px-3 py-6 text-stone-500">Sin ventas en este periodo.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</section>
