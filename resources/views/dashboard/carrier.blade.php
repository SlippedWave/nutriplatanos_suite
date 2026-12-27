@inject('dashboard', 'App\Services\DashboardService')
@php
    use App\Support\Money;

    $route = $dashboard->carrierRoute($user);
    $cash = $route ? $dashboard->cashToHandIn($route) : null;
    $goal = $dashboard->goalProgress($user);
    $debts = $dashboard->unpaidSales($user);
@endphp

@if ($route)
    <x-card :title="$route->title ?: 'Ruta del ' . $route->created_at->toLocal()->format('d/m/Y')"
        :description="$route->isActive() ? 'Abierta desde el ' . $route->created_at->toLocal()->format('d/m/Y H:i') : 'Cerrada hoy a las ' . $route->closed_at->toLocal()->format('H:i')"
        icon="truck">
        <x-slot:actions>
            <div class="flex w-full gap-2 sm:w-auto">
                @if ($route->isActive())
                    <flux:button variant="primary" icon="plus" class="flex-1" :href="route('routes.show', ['route' => $route, 'nueva_venta' => 1])" wire:navigate>Nueva venta</flux:button>
                @endif
                <flux:button variant="outline" class="flex-1" :href="route('routes.show', $route)" wire:navigate>Ver ruta</flux:button>
            </div>
        </x-slot:actions>

        <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
            <div class="surface-total p-4">
                <p class="text-sm text-gray-600">Efectivo a entregar</p>
                <p class="mt-1 text-3xl font-semibold tabular-nums {{ $cash['total'] < 0 ? 'text-danger-700' : 'text-gray-900' }}">{{ Money::format($cash['total']) }}</p>
                <dl class="mt-3 space-y-1 text-sm">
                    <div class="flex justify-between"><dt class="text-gray-600">Cobrado en efectivo</dt><dd class="tabular-nums">{{ Money::format($cash['collected']) }}</dd></div>
                    <div class="flex justify-between"><dt class="text-gray-600">Devuelto en efectivo</dt><dd class="tabular-nums">{{ Money::format(-$cash['refunded']) }}</dd></div>
                    <div class="flex justify-between"><dt class="text-gray-600">Gastos de la ruta</dt><dd class="tabular-nums">{{ Money::format(-$cash['expenses']) }}</dd></div>
                </dl>
                @if ($cash['total'] < 0)
                    <p class="mt-3 text-sm text-danger-700">Pagaste más de lo que cobraste en efectivo.</p>
                @endif
            </div>
            <div class="grid grid-cols-2 gap-4">
                @foreach (['Cajas llenas en camión' => $route->netFullBoxesOnTruck(), 'Cajas vacías en camión' => $route->netEmptyBoxesOnTruck()] as $label => $boxes)
                    <div class="surface-muted flex flex-col justify-center p-4">
                        <p class="text-sm text-gray-600">{{ $label }}</p>
                        <p class="mt-1 text-3xl font-semibold tabular-nums {{ $boxes < 0 ? 'text-danger-700' : 'text-gray-900' }}">{{ $boxes }}</p>
                    </div>
                @endforeach
            </div>
        </div>
    </x-card>
@else
    <x-card title="No tienes una ruta activa" description="Crea una ruta para registrar ventas y movimientos de cajas." icon="truck">
        <flux:button variant="primary" icon="plus" class="w-full sm:w-auto" :href="route('routes.index')" wire:navigate>Ir a mis rutas</flux:button>
    </x-card>
@endif

@if ($goal)
    <x-card title="Meta de ventas del mes" icon="flag">
        <x-dashboard.progress :percent="$goal['percent']" />
        <p class="mt-2 text-sm text-gray-600">{{ Money::format($goal['sold']) }} de {{ Money::format($goal['goal']) }}</p>
    </x-card>
@endif

<x-card title="Por cobrar en tus rutas" :description="$debts->isEmpty() ? null : Money::format($debts->sum('amount')) . ' en ' . $debts->count() . ($debts->count() === 1 ? ' venta' : ' ventas')" icon="banknotes">
    <ul class="divide-y divide-gray-100">
        @forelse ($debts->take(8) as $debt)
            <li>
                <a href="{{ route('routes.show', $debt['sale']->route_id) }}" wire:navigate class="-mx-2 flex items-center justify-between gap-3 rounded-lg px-2 py-3 hover:bg-gray-50">
                    <span class="min-w-0">
                        <span class="block truncate text-sm font-medium text-gray-900">{{ $debt['customer']?->name ?? 'Cliente eliminado' }}</span>
                        <span class="text-xs text-gray-500">Venta del {{ $debt['sale']->created_at->toLocal()->format('d/m/Y') }}</span>
                    </span>
                    <span class="flex shrink-0 items-center gap-2">
                        @if ($debt['overdue']) <x-badge tone="danger">Vencida</x-badge> @endif
                        <span class="text-sm font-semibold tabular-nums">{{ Money::format($debt['amount']) }}</span>
                    </span>
                </a>
            </li>
        @empty
            <x-empty-row>No hay ventas por cobrar.</x-empty-row>
        @endforelse
    </ul>
    @if ($debts->count() > 8)
        <p class="mt-3 text-xs text-gray-500">Se muestran las 8 más antiguas.</p>
    @endif
</x-card>
