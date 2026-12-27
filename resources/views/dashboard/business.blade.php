@inject('dashboard', 'App\Services\DashboardService')
@php
    use App\Support\Money;

    ['current' => $now, 'previous' => $before] = $dashboard->monthComparison();
    $margin = $dashboard->monthMargin();
    $carriers = $dashboard->resultsByCarrier();
    $topRoutes = $dashboard->resultsByRoute();
    $topCustomers = $dashboard->topCustomers();
    $topProducts = $dashboard->topProducts();
    $inactive = $dashboard->inactiveCustomers();
    $weeks = $dashboard->weeklyTrend();

    // El porcentaje solo tiene sentido frente a una cifra positiva.
    $versus = function (string $key) use ($now, $before) {
        $text = Money::format($before[$key]) . ' en los mismos días del mes pasado';
        if ($before[$key] <= 0) {
            return $text;
        }
        $change = (int) round(($now[$key] - $before[$key]) / $before[$key] * 100);

        return ($change > 0 ? '+' : '') . $change . '% · ' . $text;
    };
@endphp

<section class="space-y-4" aria-labelledby="business-title">
    <h2 id="business-title" class="text-lg font-semibold text-gray-900">Este mes</h2>

    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        <x-stat-card label="Vendido" :value="Money::format($now['sold'])" :hint="$versus('sold')" icon="shopping-cart" tone="primary" />
        <x-stat-card label="Cobrado" :value="Money::format($now['collected'])" :hint="$versus('collected')" icon="banknotes" tone="success" :href="route('accounting.index')" />
        <x-stat-card label="Gastado" :value="Money::format($now['spent'])" :hint="$versus('spent')" icon="receipt-percent" tone="neutral" :href="route('accounting.index')" />
        <x-stat-card label="Flujo de dinero" :value="Money::format($now['net'])" icon="scale" :tone="$now['net'] < 0 ? 'danger' : 'neutral'"
            :hint="'Cobrado menos gastos y ' . Money::format($now['refunded']) . ' devueltos en efectivo'" />
        @if ($margin['costed_sales'] > 0)
            <x-stat-card label="Margen bruto" :value="Money::format($margin['margin'])" icon="chart-bar" :tone="$margin['margin'] < 0 ? 'danger' : 'neutral'"
                :hint="($margin['percent'] !== null ? $margin['percent'] . '% de lo vendido · ' : '') . 'calculado con ' . $margin['costed_sales'] . ' de ' . $margin['sales'] . ' ventas'" />
        @else
            <x-stat-card label="Margen bruto" value="Sin datos" icon="chart-bar" hint="Captura el costo de tus productos en Recursos para calcularlo en las ventas nuevas" :href="route('resources.index')" />
        @endif
        <x-stat-card label="Saldo a favor de clientes" :value="Money::format($dashboard->creditOwed())" icon="credit-card" tone="refund" hint="Dinero que les debes, a la fecha" />
    </div>

    <x-card title="Vendido y cobrado por semana" description="Últimas 8 semanas; la última sigue en curso" icon="chart-bar">
        <x-weekly-chart :weeks="$weeks" />
    </x-card>

    <x-card title="Resultados por transportista" description="Este mes, según las rutas de cada quien" icon="users">
        @if ($carriers->isEmpty())
            <x-empty-row>Aún no hay movimientos este mes.</x-empty-row>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="text-xs text-gray-500">
                        <tr class="border-b border-gray-200">
                            <th class="py-2 pr-4 text-left font-medium">Transportista</th>
                            @foreach (['Vendido', 'Cobrado', 'Gastos', 'Devoluciones'] as $heading)
                                <th class="px-4 py-2 text-right font-medium">{{ $heading }}</th>
                            @endforeach
                            <th class="w-48 py-2 pl-4 text-left font-medium">Meta del mes</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach ($carriers as $row)
                            <tr>
                                <td class="min-w-36 py-3 pr-4 font-medium text-gray-900">{{ $row['name'] }}</td>
                                @foreach (['sold', 'collected', 'spent', 'refunded'] as $key)
                                    <td class="px-4 py-3 text-right tabular-nums">{{ Money::format($row[$key]) }}</td>
                                @endforeach
                                <td class="py-3 pl-4">
                                    @if ($row['goal'])
                                        <x-dashboard.progress :percent="(int) floor($row['sold'] / $row['goal'] * 100)" />
                                    @else
                                        <span class="text-gray-400">Sin meta</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-card>

    <div class="grid grid-cols-1 items-start gap-4 md:grid-cols-2">
        <x-card title="Rutas con más ventas" description="Este mes" icon="map">
            <ul class="divide-y divide-gray-100">
                @forelse ($topRoutes as $row)
                    <x-dashboard.row :title="$row['route']->title ?: 'Ruta #' . $row['route']->id" :value="Money::format($row['sold'])"
                        :detail="($row['route']->carrier?->name ?? 'Usuario eliminado') . ' · cobrado ' . Money::format($row['collected']) . ' · gastos ' . Money::format($row['spent'])"
                        :href="$row['route']->trashed() ? null : route('routes.show', $row['route'])" />
                @empty
                    <li><x-empty-row>Aún no hay ventas este mes.</x-empty-row></li>
                @endforelse
            </ul>
        </x-card>

        <x-card title="Mejores clientes" description="Este mes" icon="user-group">
            <ul class="divide-y divide-gray-100">
                @forelse ($topCustomers as $row)
                    <x-dashboard.row :title="$row->customer?->name ?? 'Cliente eliminado'" :value="Money::format((float) $row->sold)" :href="route('customers.show', $row->customer_id)" />
                @empty
                    <li><x-empty-row>Aún no hay ventas este mes.</x-empty-row></li>
                @endforelse
            </ul>
        </x-card>

        <x-card title="Productos más vendidos" description="Este mes, antes de devoluciones" icon="shopping-cart">
            <ul class="divide-y divide-gray-100">
                @forelse ($topProducts as $row)
                    <x-dashboard.row :title="$row->product?->name ?? 'Producto eliminado'" :detail="number_format((float) $row->units, 2) . ' unidades'" :value="Money::format((float) $row->sold)" />
                @empty
                    <li><x-empty-row>Aún no hay ventas este mes.</x-empty-row></li>
                @endforelse
            </ul>
        </x-card>

        <x-card title="Dejaron de comprar" :description="$inactive['total'] ? $inactive['total'] . ($inactive['total'] === 1 ? ' cliente' : ' clientes') . ' sin compras en 30 días' : 'Sin compras en 30 días'" icon="clock">
            <ul class="divide-y divide-gray-100">
                @forelse ($inactive['customers'] as $row)
                    <x-dashboard.row :title="$row['customer']->name" value="" :detail="'Última compra: ' . $row['last_sale']->format('d/m/Y')" :href="route('customers.show', $row['customer']->id)" />
                @empty
                    <li><x-empty-row>Ningún cliente ha dejado de comprar.</x-empty-row></li>
                @endforelse
            </ul>
        </x-card>
    </div>
</section>
