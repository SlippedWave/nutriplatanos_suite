<?php

use App\Support\BusinessTime;
use Livewire\Volt\Component;
use App\Models\Camera;
use App\Models\BoxMovement;
use App\Models\CameraStockAdjustment;
use App\Models\Customer;
use Livewire\Attributes\On;

new class extends Component {
    #[On('box-audit-updated')]
    #[On('box-balance-adjustment-saved')]
    public function refresh(): void {}
};
?>

<section class="w-full max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
    <x-welcome-section welcome-message="Auditoría de movimientos de cajas." />

    <livewire:alerts.message-banner banner-id="box-audit" />

    @php
        $cameras = Camera::orderBy('name')->get();
        $totalBoxesInCameras = $cameras->sum(fn($c) => max(0, $c->getCurrentStock()));
        $totalMovements = BoxMovement::count();
        $totalAdjustments = CameraStockAdjustment::count();
        $today = BusinessTime::utcRange(BusinessTime::today(), BusinessTime::today());
        $todayOut = BoxMovement::where('movement_type', 'warehouse_to_route')
            ->whereBetween('moved_at', $today)->sum('quantity');
        $todayIn = BoxMovement::where('movement_type', 'route_to_warehouse')
            ->whereBetween('moved_at', $today)->sum('quantity');

        $customersWithBalance = Customer::where('active', true)
            ->get()
            ->map(fn($c) => ['customer' => $c, 'balance' => $c->getBoxBalance()])
            ->filter(fn($row) => $row['balance'] !== 0)
            ->sortByDesc('balance')
            ->values();
        $totalBoxesWithCustomers = $customersWithBalance->sum('balance');
    @endphp

    {{-- Dashboard cards --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
        <x-stat-card label="Cajas en cámaras" :value="$totalBoxesInCameras" icon="home-modern" tone="primary" />
        <x-stat-card label="Cajas con clientes" :value="max(0, $totalBoxesWithCustomers)" icon="users" tone="warning" />
        <x-stat-card label="Salidas hoy" :value="$todayOut" icon="arrow-up-tray" tone="info" />
        <x-stat-card label="Entradas hoy" :value="$todayIn" icon="arrow-down-tray" tone="neutral" />
    </div>

    {{-- Camera stock breakdown --}}
    <x-card title="Stock por cámara" icon="home-modern" class="mb-6">
        <x-slot:actions>
            <flux:button
                variant="primary"
                icon="plus"
                wire:click="$dispatch('open-stock-adjustment-modal')"
                size="sm"
            >
                Ajuste manual
            </flux:button>
        </x-slot:actions>
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
            @foreach($cameras as $camera)
                @php $stock = $camera->getCurrentStock(); @endphp
                <div class="flex items-center justify-between surface-muted px-4 py-3">
                    <div>
                        <p class="text-sm font-medium text-gray-800">{{ $camera->name }}</p>
                        <p class="text-xs text-gray-500">{{ $camera->location }}</p>
                    </div>
                    <div class="text-right">
                        <p class="text-xl font-bold {{ $stock <= 0 || $camera->isBelowMinimum($stock) ? 'text-danger-600' : 'text-gray-800' }}">{{ $stock }}</p>
                        <p class="text-xs text-gray-500">cajas{{ $camera->min_stock !== null ? " · mín. {$camera->min_stock}" : '' }}</p>
                    </div>
                    <flux:button
                        variant="ghost"
                        size="xs"
                        icon="plus"
                        wire:click="$dispatch('open-stock-adjustment-modal', { cameraId: {{ $camera->id }} })"
                        class="ml-2"
                    />
                </div>
            @endforeach
        </div>
    </x-card>

    {{-- Customer box balances --}}
    <x-card title="Saldos de cajas por cliente" icon="users" class="mb-6">
        @if($customersWithBalance->isEmpty())
            <p class="text-sm text-gray-400">Todos los clientes tienen saldo en cero.</p>
        @else
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
                @foreach($customersWithBalance as $row)
                    <div class="flex items-center justify-between surface-muted px-4 py-3">
                        <div class="min-w-0 flex-1">
                            <p class="text-sm font-medium text-gray-800 truncate">{{ $row['customer']->name }}</p>
                        </div>
                        <div class="flex items-center gap-3 ml-3 shrink-0">
                            <div class="text-right">
                                <p class="text-xl font-bold {{ $row['balance'] < 0 ? 'text-danger-600' : 'text-gray-800' }}">
                                    {{ $row['balance'] }}
                                </p>
                                <p class="text-xs text-gray-500">cajas</p>
                            </div>
                            <flux:button
                                variant="ghost"
                                size="xs"
                                icon="pencil-square"
                                wire:click="$dispatch('open-box-balance-adjustment-modal', { customerId: {{ $row['customer']->id }} })"
                            />
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </x-card>

    {{-- All movements table --}}
    <x-card title="Historial de movimientos" icon="arrows-right-left">
        <livewire:box-audit.box-movements-table />
    </x-card>

    <livewire:box-audit.create-stock-adjustment-modal />
    <livewire:customers.create-box-balance-adjustment-modal />
</section>
