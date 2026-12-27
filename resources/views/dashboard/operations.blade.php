@inject('dashboard', 'App\Services\DashboardService')
@php
    use App\Support\Money;

    $routes = $dashboard->activeRoutes();
    $debt = $dashboard->receivables();
    $boxes = $dashboard->boxesWithCustomers();
    $cameras = $dashboard->cameraStock();
    $lowCameras = $cameras->where('low', true)->count();
    $staleRoutes = $routes->where('stale', true)->count();
    $days = fn (int $n) => $n === 0 ? 'hoy' : "hace {$n} " . ($n === 1 ? 'día' : 'días');
@endphp

<section class="space-y-4" aria-labelledby="operations-title">
    <h2 id="operations-title" class="text-lg font-semibold text-gray-900">Pendientes de hoy</h2>

    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <x-stat-card label="Rutas activas" :value="$routes->count()" icon="truck" :tone="$staleRoutes ? 'warning' : 'primary'"
            :hint="$staleRoutes ? $staleRoutes . ' con más de un día abierta' . ($staleRoutes === 1 ? '' : 's') : null" :href="route('routes.index')" />
        <x-stat-card label="Por cobrar" :value="Money::format($debt['total'])" icon="banknotes" :tone="$debt['overdue'] > 0 ? 'warning' : 'neutral'"
            :hint="$debt['overdue'] > 0 ? Money::format($debt['overdue']) . ' vencido' : null" />
        <x-stat-card label="Cajas con clientes" :value="number_format($boxes['total'])" icon="archive-box" tone="info" :href="route('box-audit.index')" />
        <x-stat-card label="Cajas en cámaras" :value="number_format($cameras->sum(fn ($row) => max(0, $row['stock'])))" icon="home-modern" :tone="$lowCameras ? 'danger' : 'neutral'"
            :hint="$lowCameras ? $lowCameras . ($lowCameras === 1 ? ' cámara con pocas cajas' : ' cámaras con pocas cajas') : null" :href="route('box-audit.index')" />
    </div>

    <x-card title="Rutas activas" icon="truck">
        @if ($routes->isEmpty())
            <x-empty-row>No hay rutas activas.</x-empty-row>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="text-xs text-gray-500">
                        <tr class="border-b border-gray-200">
                            <th class="py-2 pr-4 text-left font-medium">Ruta</th>
                            <th class="px-4 py-2 text-left font-medium">Abierta desde</th>
                            <th class="px-4 py-2 text-right font-medium">Vendido</th>
                            <th class="px-4 py-2 text-right font-medium">Cobrado</th>
                            <th class="whitespace-nowrap py-2 pl-4 text-right font-medium">Cajas llenas / vacías</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach ($routes as $row)
                            <tr>
                                <td class="min-w-36 py-3 pr-4">
                                    <a href="{{ route('routes.show', $row['route']) }}" wire:navigate class="font-medium text-gray-900 hover:underline">{{ $row['route']->title ?: 'Ruta #' . $row['route']->id }}</a>
                                    <p class="text-xs text-gray-500">{{ $row['route']->carrier?->name ?? 'Usuario eliminado' }}</p>
                                </td>
                                <td class="whitespace-nowrap px-4 py-3">
                                    {{ $row['route']->created_at->toLocal()->format('d/m/Y H:i') }}
                                    @if ($row['stale']) <x-badge tone="warning" class="ml-1">Más de un día</x-badge> @endif
                                </td>
                                <td class="px-4 py-3 text-right tabular-nums">{{ Money::format($row['sold']) }}</td>
                                <td class="px-4 py-3 text-right tabular-nums">{{ Money::format($row['collected']) }}</td>
                                <td class="py-3 pl-4 text-right tabular-nums {{ min($row['full_boxes'], $row['empty_boxes']) < 0 ? 'text-danger-700' : '' }}">{{ $row['full_boxes'] }} / {{ $row['empty_boxes'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-card>

    <div class="grid grid-cols-1 items-start gap-4 lg:grid-cols-3">
        <x-card title="Clientes por cobrar" description="Según los días desde la venta" icon="banknotes">
            <dl class="mb-3 grid grid-cols-3 gap-2 text-center">
                @foreach ($debt['buckets'] as $label => $amount)
                    <div class="surface-muted px-1 py-2">
                        <dt class="text-xs text-gray-500">{{ $label }}</dt>
                        <dd class="mt-0.5 text-sm font-semibold tabular-nums {{ $loop->last && $amount > 0 ? 'text-danger-700' : 'text-gray-900' }}">{{ Money::format($amount) }}</dd>
                    </div>
                @endforeach
            </dl>
            <ul class="divide-y divide-gray-100">
                @forelse ($debt['customers'] as $row)
                    <x-dashboard.row :title="$row['customer']?->name ?? 'Cliente eliminado'" :detail="'Venta más antigua: ' . $days($row['oldest'])" :value="Money::format($row['amount'])"
                        :href="$row['customer'] ? route('customers.show', $row['customer']->id) : null">
                        @if ($row['overdue'] > 0) <x-badge tone="danger">Vencido</x-badge> @endif
                    </x-dashboard.row>
                @empty
                    <li><x-empty-row>Nadie debe nada.</x-empty-row></li>
                @endforelse
            </ul>
        </x-card>

        <x-card title="Cajas sin devolver" description="Clientes con más cajas" icon="archive-box">
            <ul class="divide-y divide-gray-100">
                @forelse ($boxes['customers'] as $row)
                    <x-dashboard.row :title="$row['customer']->name" :value="$row['boxes'] . ($row['boxes'] === 1 ? ' caja' : ' cajas')"
                        :detail="$row['last_return'] ? 'Última devolución: ' . $row['last_return']->format('d/m/Y') : 'Nunca ha devuelto cajas'"
                        :href="route('customers.show', $row['customer']->id)" />
                @empty
                    <li><x-empty-row>Ningún cliente tiene cajas pendientes.</x-empty-row></li>
                @endforelse
            </ul>
        </x-card>

        <x-card title="Cajas por cámara" icon="home-modern">
            <ul class="divide-y divide-gray-100">
                @forelse ($cameras as $row)
                    <x-dashboard.row :title="$row['camera']->name" :value="$row['stock'] . ' cajas'"
                        :detail="$row['camera']->min_stock !== null ? 'Mínimo: ' . $row['camera']->min_stock : $row['camera']->location">
                        @if ($row['low']) <x-badge tone="danger">Pocas cajas</x-badge> @endif
                    </x-dashboard.row>
                @empty
                    <li><x-empty-row>No hay cámaras registradas.</x-empty-row></li>
                @endforelse
            </ul>
        </x-card>
    </div>
</section>
