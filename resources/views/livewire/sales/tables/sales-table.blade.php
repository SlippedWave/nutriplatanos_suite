<div class="space-y-6">
    {{-- Child components need explicit keys: without them Livewire recreates every
         modal and banner on refresh and the confirmation message is lost. --}}
    <livewire:alerts.message-banner wire:key="message-banner-sales" banner-id="sales" />

    <div class="flex flex-col gap-4">
        <div class="surface p-3 sm:p-4">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div class="flex-1">
                    <flux:input wire:model.live.debounce.300ms="search" placeholder="Buscar ventas..." type="search"
                        class="w-full" />
                </div>
                <div class="flex flex-col gap-4 sm:flex-row sm:items-center">
                    <flux:button :variant="$includeDeleted ? 'filled' : 'outline'" wire:click="toggleIncludeDeleted"
                        :aria-pressed="$includeDeleted ? 'true' : 'false'"
                        aria-label="{{ $includeDeleted ? __('Ocultar ventas eliminadas') : __('Incluir ventas eliminadas') }}"
                        size="sm">
                        <span class="hidden sm:inline">{{ $includeDeleted ? __('Ocultar eliminadas') : __('Incluir eliminadas') }}</span>
                        <span class="sm:hidden">{{ $includeDeleted ? __('Ocultar') : __('Eliminadas') }}</span>
                    </flux:button>

                    <flux:select wire:model.live="dateFilter" class="flex-1 min-w-40">
                        <option value="all">Todas las fechas</option>
                        <option value="today">Hoy</option>
                        <option value="week">Esta semana</option>
                        <option value="month">Este mes</option>
                    </flux:select>

                    <flux:select wire:model.live="perPage" class="w-20">
                        <option value="10">10</option>
                        <option value="25">25</option>
                        <option value="50">50</option>
                        <option value="100">100</option>
                    </flux:select>

                    @if ($contextCustomerId === null && $canCreateNewSale)
                        <flux:button variant="primary" wire:click="togglePendingAndPartialSales"
                            class="btn-secondary" size="sm">
                            <span class="hidden sm:inline">{{ $showPendingAndPartialSales ? __('Ocultar') : __('Mostrar') }} ventas pendientes y parciales</span>
                            <span class="sm:hidden">{{ $showPendingAndPartialSales ? __('Ocultar') : __('Mostrar') }} Pendientes/Parciales</span>
                        </flux:button>
                    @endif

                    @if ($canCreateNewSale)
                        <flux:button variant="primary" icon="plus" wire:click="openCreateModal" class="w-full sm:w-auto">
                            <span class="hidden sm:inline">{{ __('Nueva Venta') }}</span>
                            <span class="sm:hidden">{{ __('Nueva') }}</span>
                        </flux:button>
                    @endif
                </div>
            </div>
        </div>
    </div>

    <!-- Date Range Indicator -->
    @if ($dateFilter !== 'all' && $startDate && $endDate)
        <div class="rounded-xl bg-info-50 p-3 ring-1 ring-inset ring-info-200">
            <div class="flex items-center">
                <div class="flex-shrink-0">
                    <flux:icon.calendar class="w-5 h-5 text-info-400" />
                </div>
                <div class="ml-3">
                    <p class="text-sm text-info-700">
                        <span class="font-medium">Filtro activo:</span>
                        @if ($dateFilter === 'today')
                            Ventas de hoy ({{ \Carbon\Carbon::parse($startDate)->format('d/m/Y') }})
                        @elseif($dateFilter === 'week')
                            Ventas de esta semana ({{ \Carbon\Carbon::parse($startDate)->format('d/m') }} -
                            {{ \Carbon\Carbon::parse($endDate)->format('d/m/Y') }})
                        @elseif($dateFilter === 'month')
                            Ventas de este mes ({{ \Carbon\Carbon::parse($startDate)->format('M Y') }})
                        @endif
                    </p>
                </div>
                <div class="ml-auto">
                    <button wire:click="$set('dateFilter', 'all')"
                        class="text-info-600 hover:text-info-800 text-sm font-medium">
                        Limpiar filtro
                    </button>
                </div>
            </div>
        </div>
    @endif

    <!-- Table -->
    <div class="surface overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200">
                <thead class="bg-gray-50">
                    <tr>
                        <th wire:click="sortBy('created_at')"
                            class="px-4 py-3 text-center text-xs font-medium text-gray-500 uppercase tracking-wider cursor-pointer hover:bg-gray-100">
                            <div class="flex items-center justify-center">
                                <span>Fecha</span>
                                @if ($sortField === 'created_at')
                                    <flux:icon.chevron-up
                                        class="w-4 h-4 ml-1 {{ $sortDirection === 'desc' ? 'rotate-180' : '' }}" />
                                @endif
                            </div>
                        </th>

                        <th wire:click="sortBy('customer_id')"
                            class="px-4 py-3 text-center text-xs font-medium text-gray-500 uppercase tracking-wider cursor-pointer hover:bg-gray-100">
                            <div class="flex items-center justify-center">
                                <span>Cliente</span>
                                @if ($sortField === 'customer_id')
                                    <flux:icon.chevron-up
                                        class="w-4 h-4 ml-1 {{ $sortDirection === 'desc' ? 'rotate-180' : '' }}" />
                                @endif
                            </div>
                        </th>

                        <th class="px-4 py-3 text-center text-xs font-medium text-gray-500 uppercase tracking-wider">
                            Productos
                        </th>

                        <th class="px-4 py-3 text-center text-xs font-medium text-gray-500 uppercase tracking-wider">
                            Total
                        </th>

                        <th class="px-4 py-3 text-center text-xs font-medium text-gray-500 uppercase tracking-wider">
                            Devolución
                        </th>

                        <th class="px-4 py-3 text-center text-xs font-medium text-gray-500 uppercase tracking-wider">
                            Estado
                        </th>

                        <th wire:click="sortBy('user_id')"
                            class="px-4 py-3 text-center text-xs font-medium text-gray-500 uppercase tracking-wider cursor-pointer hover:bg-gray-100">
                            <div class="flex items-center justify-center">
                                <span>Vendedor</span>
                                @if ($sortField === 'user_id')
                                    <flux:icon.chevron-up
                                        class="w-4 h-4 ml-1 {{ $sortDirection === 'desc' ? 'rotate-180' : '' }}" />
                                @endif
                            </div>
                        </th>

                        <th class="px-4 py-3 text-center text-xs font-medium text-gray-500 uppercase tracking-wider">
                            Acciones
                        </th>
                    </tr>
                </thead>
                <tbody class="bg-white divide-y divide-gray-200">
                    @forelse($sales as $sale)
                        <tr class="hover:bg-gray-50 {{ $sale->trashed() ? 'opacity-60' : '' }}">
                            <td class="px-4 py-4 whitespace-nowrap text-sm text-gray-900 text-center">
                                {{ $sale->created_at->toLocal()->format('d/m/Y H:i') }}
                                @if ($sale->trashed())
                                    <div class="text-xs text-danger-500 mt-1">Eliminada</div>
                                @endif
                            </td>

                            <td class="px-4 py-4 whitespace-nowrap text-center">
                                <div class="text-sm font-medium text-gray-900">
                                    {{ $sale->customer->name ?? 'Cliente eliminado' }}
                                </div>
                                @if ($sale->customer?->email)
                                    <div class="text-sm text-gray-500">
                                        {{ $sale->customer->email }}
                                    </div>
                                @endif
                            </td>

                            <td class="px-4 py-4 whitespace-nowrap text-center">
                                <div class="text-sm text-gray-900">
                                    {{ $sale->productList->count() }} producto(s)
                                </div>
                                <div class="text-xs text-gray-500">
                                    {{ number_format($sale->productList->sum('quantity'), 2) }} unidades
                                </div>
                            </td>

                            <td class="px-4 py-4 whitespace-nowrap text-sm font-medium text-gray-900 text-center">
                                ${{ number_format($sale->productList->sum('total_price'), 2) }}
                            </td>

                            <td class="px-4 py-4 whitespace-nowrap text-center">
                                @if ($sale->refund)
                                    <x-badge tone="refund"><flux:icon.arrow-uturn-left class="w-3 h-3" />
                                        ${{ number_format($sale->refund->refunded_amount, 2) }}</x-badge>
                                @else
                                    <span class="text-xs text-gray-400">—</span>
                                @endif
                            </td>

                            <td class="px-4 py-4 whitespace-nowrap text-center">
                                <x-payment-status :status="$sale->payment_status" />
                            </td>

                            <td class="px-4 py-4 whitespace-nowrap text-sm text-gray-900 text-center">
                                {{ $sale->user->name ?? 'Usuario eliminado' }}
                            </td>

                            <td class="px-4 py-4 whitespace-nowrap text-center">
                                <div class="flex items-center justify-center">
                                    <flux:button size="sm" variant="ghost"
                                        wire:click="$dispatch('open-view-sale-modal', { saleId: {{ $sale->id }} })" icon="eye"
                                        aria-label="Ver venta" />

                                    @if (!$sale->trashed())
                                        <!-- Payment Actions (only for unpaid/partial sales) -->
                                        @if (in_array($sale->payment_status, ['pending', 'partial']) && Auth::user()->can('collect', $sale))
                                            <flux:button size="sm" variant="ghost"
                                                wire:click="$dispatch('open-add-payment-modal', { saleId: {{ $sale->id }} })"
                                                icon="credit-card" aria-label="Agregar pago"
                                                class="text-success-600 hover:text-success-700" />
                                        @endif

                                        <!-- Payment History (for all sales with payments) -->
                                        @if ($sale->payments && $sale->payments->count() > 0)
                                            <flux:button size="sm" variant="ghost"
                                                wire:click="$dispatch('open-payment-history-modal', { saleId: {{ $sale->id }} })"
                                                icon="clock" aria-label="Historial de pagos"
                                                class="text-info-600 hover:text-info-700" />
                                        @endif

                                        @if (!$sale->refund && Auth::user()->can('refund', $sale))
                                            <flux:button size="sm" variant="ghost"
                                                wire:click="openRefundModal({{ $sale->id }})"
                                                icon="arrow-uturn-left" aria-label="Registrar devolución"
                                                class="text-orange-600 hover:text-orange-700" />
                                        @endif

                                        @can('update', $sale)
                                        <flux:button size="sm" variant="ghost"
                                            wire:click="$dispatch('open-update-sale-modal', { saleId: {{ $sale->id }} })" icon="pencil"
                                            aria-label="Editar venta" />

                                        <flux:button size="sm" variant="ghost"
                                            wire:click="$dispatch('open-delete-sale-modal', { saleId: {{ $sale->id }} })" icon="trash"
                                            aria-label="Eliminar venta" />
                                        @endcan
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-4 py-4 text-center text-sm text-gray-500">
                                @if ($search)
                                    No se encontraron ventas que coincidan con "{{ $search }}".
                                @else
                                    No hay ventas registradas.
                                @endif
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <!-- Pagination -->
        @if ($sales->hasPages())
            <div class="px-6 py-3 border-t border-gray-200">
                {{ $sales->links() }}
            </div>
        @endif
    </div>

    <!-- Results Info -->
    <div class="flex items-center justify-between text-sm text-gray-500">
        <div>
            Mostrando {{ $sales->firstItem() ?? 0 }} - {{ $sales->lastItem() ?? 0 }}
            de {{ $sales->total() }} ventas
        </div>

        @if ($search)
            <button wire:click="$set('search', '')" class="font-medium text-primary-700 hover:text-primary-800">
                Limpiar búsqueda
            </button>
        @endif
    </div>

    <!-- Total Summary -->
    <div class="surface-total p-4">
        <div class="flex justify-between items-center">
            <span class="text-sm font-medium text-gray-900">
                Total de ventas:
            </span>
            <span class="text-lg font-bold text-gray-900">
                ${{ number_format($totalAmount, 2) }}
            </span>
        </div>
    </div>

    <!-- Modals -->
    <livewire:sales.create-sale-modal wire:key="create-sale-modal" :contextRouteId="$contextRouteId" :contextCustomerId="$contextCustomerId" />
    <livewire:sales.update-sale-modal wire:key="update-sale-modal" :contextRouteId="$contextRouteId" :contextCustomerId="$contextCustomerId" />
    <livewire:sales.view-sale-modal wire:key="view-sale-modal" />
    <livewire:sales.delete-sale-modal wire:key="delete-sale-modal" />
    <livewire:sales.payment-history-modal wire:key="payment-history-modal" />
    <livewire:sales.add-payment-modal wire:key="add-payment-modal" :contextRouteId="$contextRouteId" />

    <livewire:refunds.create-refund-modal wire:key="create-refund-modal" />
    <livewire:refunds.update-refund-modal wire:key="update-refund-modal" />
    <livewire:refunds.delete-refund-modal wire:key="delete-refund-modal" />
</div>
