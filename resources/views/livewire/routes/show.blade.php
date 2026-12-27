<?php

use Livewire\Volt\Component;
use App\Models\Route;
use App\Services\RouteService;
use Livewire\Attributes\On;

new class extends Component {
    public $selectedRoute;

    protected RouteService $routeService;

    protected $listeners = [
        'routes-info-updated' => '$refresh',
    ];

    public function boot(RouteService $routeService)
    {
        $this->routeService = $routeService;
    }

    public function mount()
    {
        $this->selectedRoute = Route::findOrFail(request()->route('route'));
        abort_unless(auth()->user()->can('view', $this->selectedRoute), 403);
        if (session()->has('banner')) {
            $this->dispatch('show-message-banner', [
                'text' => session('banner.text'),
                'type' => session('banner.type'),
                'duration' => session('banner.duration', 5000),
                'bannerId' => session('banner.bannerId', 'default'),
            ]);
        }
    }
};
?>
<section class="w-full">
    <livewire:alerts.message-banner wire:key="message-banner-routes" banner-id="routes" />
    <x-layouts.routes.layout :heading="$selectedRoute->title ?? 'Detalles de la Ruta'" :subheading="'Información detallada de la ruta creada el ' . $selectedRoute->created_at->toLocal()->format('d/m/Y')">
        {{-- "Nueva venta" en el panel llega aquí con ?nueva_venta=1 --}}
        @if (request()->boolean('nueva_venta') && $selectedRoute->isActive())
            <div x-data x-init="history.replaceState(history.state, '', location.pathname); setTimeout(() => Livewire.dispatch('open-create-sale-modal'))"></div>
        @endif
        <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
            <h2 class="text-xl font-semibold text-gray-900">Detalles de la Ruta</h2>
            @if($selectedRoute->isActive())
            <div>
                <flux:button.group>
                    <flux:button variant="primary"
                        class="btn-secondary"
                        icon="pencil"
                        wire:click="$dispatch('open-update-route-modal', { id: {{ $selectedRoute->id }} })">
                        <span class="hidden sm:inline">Editar ruta</span>
                        <span class="sm:hidden">Editar</span>
                    </flux:button>
                    <flux:button
                        variant="primary"
                        icon="folder"

                        wire:click="$dispatch('open-close-route-modal', { id: {{ $selectedRoute->id }} })">
                        <span class="hidden sm:inline">Cerrar ruta</span>
                        <span class="sm:hidden">Cerrar</span>
                    </flux:button>
                </flux:button.group>
            </div>
            @endif
        </div>

        <x-card class="mt-2">
            <dl class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                <x-detail-item label="Nombre">{{ $selectedRoute->title ?? 'Ruta creada en ' . $selectedRoute->created_at->toLocal()->format('d/m/Y') }}</x-detail-item>
                <x-detail-item label="Inició">{{ $selectedRoute->created_at->toLocal()->format('d/m/Y H:i') }}</x-detail-item>
                @if($selectedRoute->status)
                    <x-detail-item label="Estado"><x-route-status :status="$selectedRoute->status" /></x-detail-item>
                @endif
                @if($selectedRoute->carrier)
                    <x-detail-item label="Transportista">{{ $selectedRoute->carrier->name }}</x-detail-item>
                @endif
            </dl>
        </x-card>


        @livewire('notes.notes-displayer', ['notable_type' => Route::class, 'notable_id' => $selectedRoute->id], key('notes-displayer'))

        <!-- Sales History Section -->
        <div class="mt-2">
            <div class="flex items-center justify-between mb-4">
                <h3 class="text-lg font-medium text-gray-900">Historial de Ventas en Ruta
                </h3>
            </div>
            @livewire('sales.tables.sales-table', ['route_id' => $selectedRoute->id], key('sales-table'))
        </div>
    <flux:separator class="my-6" />

        <div class="mt-2">
            <div class="flex items-center justify-between mb-4">
                <h3 class="text-lg font-medium text-gray-900">Historial de Gastos en Ruta</h3>
            </div>
            <div class="py-4">
                <livewire:alerts.message-banner wire:key="message-banner-expenses" banner-id="expenses" />
            </div>
            @livewire('accounting.expenses.tables.expenses-table', ['route_id' => $selectedRoute->id], key('expenses-table'))
        </div>

    <flux:separator class="my-6" />

        {{-- Box summary + movements history --}}
        <div class="mt-2">
            <div class="flex items-center justify-between mb-4">
                <h3 class="text-lg font-medium text-gray-900">Movimientos de Cajas</h3>
            </div>

            @php
                $boxSummary = $selectedRoute->getBoxSummary();
            @endphp

            {{-- Summary card --}}
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
                <x-stat-card label="Tomadas de cámaras" :value="$boxSummary['taken_from_cameras']" icon="arrow-up-tray" tone="info" />
                <x-stat-card label="Entregadas a clientes" :value="$boxSummary['delivered_to_customers']" icon="truck" tone="success" />
                <x-stat-card label="Recibidas de clientes" :value="$boxSummary['returned_by_customers']" icon="arrow-uturn-left" tone="warning" />
                <x-stat-card label="Devueltas a cámaras" :value="$boxSummary['returned_to_cameras']" icon="home-modern" tone="neutral" />
                <x-stat-card label="Enviadas a rutas" :value="$boxSummary['sent_to_routes']" icon="arrow-right" tone="info" />
                <x-stat-card label="Recibidas de rutas" :value="$boxSummary['received_from_routes']" icon="arrow-left" tone="neutral" />
                {{-- Boxes with product: what the carrier still has available to deliver. --}}
                <x-stat-card label="Con producto en camión" :value="$boxSummary['net_full_on_truck']" icon="archive-box" tone="primary" />
                {{-- Empties hold no product but remain the carrier's responsibility. --}}
                <x-stat-card label="Vacías en camión" :value="$boxSummary['net_empty_on_truck']" icon="cube-transparent" tone="neutral" />
            </div>

            {{-- Movements history --}}
            @php
                $movements = $selectedRoute->boxMovementsForDisplay();
            @endphp

            @if($movements->isNotEmpty())
                <div class="surface overflow-hidden">
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Tipo</th>
                                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Cámara</th>
                                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Ruta contraparte</th>
                                    <th class="px-4 py-3 text-center text-xs font-medium text-gray-500 uppercase tracking-wider">Cajas</th>
                                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Contenido</th>
                                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Fecha</th>
                                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Estado</th>
                                </tr>
                            </thead>
                            <tbody class="bg-white divide-y divide-gray-200">
                                @foreach($movements as $movement)
                                    @php
                                        $superseded = $movement->trashed();
                                        $contentLabel = \App\Models\BoxMovement::BOX_CONTENT_STATUSES[$movement->box_content_status] ?? $movement->box_content_status;
                                    @endphp
                                    <tr class="{{ $superseded ? 'opacity-40' : 'hover:bg-gray-50' }}">
                                        <td class="px-4 py-3 text-sm">
                                            <x-movement-type :type="$movement->movement_type" />
                                        </td>
                                        <td class="px-4 py-3 text-sm text-gray-700">
                                            {{ $movement->camera?->name ?? '—' }}
                                        </td>
                                        <td class="px-4 py-3 text-sm text-gray-700">
                                            @if($movement->movement_type === 'route_to_route')
                                                @php
                                                    $counterpart = $movement->counterpartRouteFor($selectedRoute->id);
                                                    $direction   = $movement->transferDirectionFor($selectedRoute->id);
                                                    $dirLabel     = \App\Models\BoxMovement::TRANSFER_DIRECTIONS[$direction] ?? '';
                                                    $counterpartId = (int) $movement->route_id === (int) $selectedRoute->id
                                                        ? $movement->related_route_id
                                                        : $movement->route_id;
                                                @endphp
                                                <span class="text-gray-500">{{ $dirLabel }}</span>
                                                {{ $counterpart->title ?? ('Ruta #' . $counterpartId) }}
                                            @else
                                                —
                                            @endif
                                        </td>
                                        <td class="px-4 py-3 text-sm text-gray-900 text-center font-semibold">
                                            {{ $movement->quantity }}
                                        </td>
                                        <td class="px-4 py-3 text-sm text-gray-500">
                                            {{ $contentLabel }}
                                        </td>
                                        <td class="px-4 py-3 text-sm text-gray-500">
                                            {{ $movement->moved_at->toLocal()->format('d/m/Y H:i') }}
                                        </td>
                                        <td class="px-4 py-3 text-sm">
                                            @if($superseded)
                                                <x-badge tone="danger">Invalidado</x-badge>
                                            @else
                                                <x-badge tone="success">Confirmado</x-badge>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @else
                <p class="text-sm text-gray-400">No hay movimientos de cajas registrados para esta ruta.</p>
            @endif
        </div>

        <livewire:routes.update-route-modal wire:key="update-route-modal" />
        <livewire:routes.close-route-modal wire:key="close-route-modal" />
    </x-layouts.routes.layout>
</section>