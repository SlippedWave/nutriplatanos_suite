<div class="space-y-6">
    @if ($canCreateNewExpense)
        <div class="flex justify-end">
            <flux:button variant="primary" icon="plus" wire:click="$dispatch('open-create-expense-modal')"
                class="w-full sm:w-auto">
                {{ __('Crear nuevo gasto') }}
            </flux:button>
        </div>
    @endif

    @if(!$hideFilters)
    <div class="flex flex-col gap-4">
        <div class="surface p-3 sm:p-4">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div class="flex-1">
                    <div class="w-full">
                        <flux:input
                            wire:model.live.debounce.300ms="search"
                            placeholder="Buscar gastos..."
                            type="search"
                            class="w-full"
                        />
                    </div>
                </div>
                <div class="flex flex-col gap-4 sm:flex-row sm:items-center">
                    <flux:button
                        :variant="$includeDeletedExpenses ? 'filled' : 'outline'"
                        wire:click="toggleIncludeDeletedExpenses"
                        :aria-pressed="$includeDeletedExpenses ? 'true' : 'false'"
                        aria-label="{{ $includeDeletedExpenses ? __('Ocultar gastos eliminados') : __('Incluir gastos eliminados') }}"
                        size="sm"
                    >
                        <span class="hidden sm:inline">{{ $includeDeletedExpenses ? __('Ocultar eliminadas') : __('Incluir eliminadas') }}</span>
                        <span class="sm:hidden">{{ $includeDeletedExpenses ? __('Ocultar') : __('Eliminadas') }}</span>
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

                </div>
            </div>
        </div>
    </div>


    <!-- Date Range Indicator -->
    @if($dateFilter !== 'all' && $startDate && $endDate)
    <div class="rounded-xl bg-info-50 p-3 ring-1 ring-inset ring-info-200">
        <div class="flex items-center">
            <div class="flex-shrink-0">
                <flux:icon.calendar class="w-5 h-5 text-info-400" />
            </div>
            <div class="ml-3">
                <p class="text-sm text-info-700">
                    <span class="font-medium">Filtro activo:</span>
                    @if($dateFilter === 'today')
                        Gastos de hoy ({{ \Carbon\Carbon::parse($startDate)->format('d/m/Y') }})
                    @elseif($dateFilter === 'week')
                        Gastos de esta semana ({{ \Carbon\Carbon::parse($startDate)->format('d/m') }} - {{ \Carbon\Carbon::parse($endDate)->format('d/m/Y') }})
                    @elseif($dateFilter === 'month')
                        Gastos de este mes ({{ \Carbon\Carbon::parse($startDate)->format('M Y') }})
                    @endif
                </p>
            </div>
            <div class="ml-auto">
                <button wire:click="$set('dateFilter', 'all')" class="text-info-600 hover:text-info-800 text-sm font-medium">
                    Limpiar filtro
                </button>
            </div>
        </div>
    </div>
    @endif
    @endif

    <!-- Table -->
    <div class="surface overflow-hidden">

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200">
                <thead class="bg-gray-50">
                    <tr>
                        <th wire:click="sortBy('created_at')" class="px-6 py-3 text-center text-xs font-medium text-gray-500 uppercase tracking-wider cursor-pointer hover:bg-gray-100">
                            <div class="flex items-center justify-center">
                                <span>Fecha</span>
                                @if($sortField === 'created_at')
                                    <flux:icon.chevron-up class="w-4 h-4 ml-1 {{ $sortDirection === 'desc' ? 'rotate-180' : '' }}" />
                                @endif
                            </div>
                        </th>

                        @if (!$contextRouteId)
                        <th wire:click="sortBy('route_id')" class="px-6 py-3 text-center text-xs font-medium text-gray-500 uppercase tracking-wider cursor-pointer hover:bg-gray-100">
                            <div class="flex items-center justify-center">
                                <span>Ruta</span>
                                @if($sortField === 'route_id')
                                    <flux:icon.chevron-up class="w-4 h-4 ml-1 {{ $sortDirection === 'desc' ? 'rotate-180' : '' }}" />
                                @endif
                            </div>
                        </th>
                        @endif

                        @if (!$contextUserId)
                        <th wire:click="sortBy('user_id')" class="px-6 py-3 text-center text-xs font-medium text-gray-500 uppercase tracking-wider cursor-pointer hover:bg-gray-100">
                            <div class="flex items-center justify-center">
                                <span>Usuario</span>
                                @if($sortField === 'user_id')
                                    <flux:icon.chevron-up class="w-4 h-4 ml-1 {{ $sortDirection === 'desc' ? 'rotate-180' : '' }}" />
                                @endif
                            </div>
                        </th>
                        @endif

                        <th class="px-6 py-3 text-center text-xs font-medium text-gray-500 uppercase tracking-wider">
                            Descripción
                        </th>

                        <th class="px-6 py-3 text-center text-xs font-medium text-gray-500 uppercase tracking-wider">
                            Cantidad
                        </th>

                        <th class="px-6 py-3 text-center text-xs font-medium text-gray-500 uppercase tracking-wider">
                            Acciones
                        </th>
                    </tr>
                </thead>
                <tbody class="bg-white divide-y divide-gray-200">
                    @forelse($expenses as $expense)
                        <tr class="hover:bg-gray-50 {{ $expense->trashed() ? 'opacity-60' : '' }}">
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 text-center">
                                {{ $expense->created_at->toLocal()->format('d/m/Y H:i') }}
                                @if($expense->trashed())
                                    <div class="text-xs text-danger-500 mt-1">Eliminada</div>
                                @endif
                            </td>

                            @if(!$contextRouteId)
                            <td class="px-6 py-4 whitespace-nowrap text-center">
                                <div class="text-sm font-medium text-gray-900">
                                    {{ $expense->route->title ?? 'Ruta eliminada' }}
                                </div>
                            </td>
                            @endif

                            @if(!$contextUserId)
                            <td class="px-6 py-4 text-center">
                                <div class="text-sm text-gray-900">
                                    {{ $expense->user->name ?? 'Usuario eliminado' }}
                                </div>
                            </td>
                            @endif

                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 text-center">
                                {{ $expense->description }}
                            </td>

                            <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900 text-center">
                                ${{ number_format($expense->amount, 2) }}
                            </td>

                            <td class="px-6 py-4 whitespace-nowrap text-center">
                                <div class="flex items-center justify-center space-x-2">
                                    <flux:button
                                        size="sm"
                                        variant="ghost"
                                        wire:click="$dispatch('open-view-expense-modal', { expenseId: {{ $expense->id }} })"
                                        icon="eye"
                                        aria-label="Ver gasto"
                                    />

                                    @if(!$expense->trashed() && Auth::user()->can('update', $expense))
                                        <flux:button
                                            size="sm"
                                            variant="ghost"
                                            wire:click="$dispatch('open-update-expense-modal', { expenseId: {{ $expense->id }} })"
                                            icon="pencil"
                                            aria-label="Editar gasto"
                                        />

                                        <flux:button
                                            size="sm"
                                            variant="ghost"
                                            wire:click="$dispatch('open-delete-expense-modal', { expenseId: {{ $expense->id }} })"
                                            icon="trash"
                                            aria-label="Eliminar gasto"
                                        />
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-6 py-4 text-center text-sm text-gray-500">
                                @if($search)
                                    No se encontraron gastos que coincidan con "{{ $search }}".
                                @else
                                    No hay gastos registrados.
                                @endif
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <!-- Pagination -->
        @if($expenses->hasPages())
            <div class="px-6 py-3 border-t border-gray-200">
                {{ $expenses->links() }}
            </div>
        @endif
    </div>

    <!-- Results Info -->
    <div class="flex items-center justify-between text-sm text-gray-500">
        <div>
            Mostrando {{ $expenses->firstItem() ?? 0 }} - {{ $expenses->lastItem() ?? 0 }}
            de {{ $expenses->total() }} gastos
        </div>

        @if($search)
            <button
                wire:click="$set('search', '')"
                class="font-medium text-primary-700 hover:text-primary-800"
            >
                Limpiar búsqueda
            </button>
        @endif
    </div>

    <!-- Total Summary -->
    <div class="surface-total p-4">
        <div class="flex justify-between items-center">
            <span class="text-sm font-medium text-gray-900">
                Total de gastos:
            </span>
            <span class="text-lg font-bold text-gray-900">
                ${{ number_format($totalAmount, 2) }}
            </span>
        </div>
    </div>

    <!-- Modals -->
    <livewire:accounting.expenses.create-expense-modal wire:key="create-expense-modal"
        :context-user-id="$contextUserId"
        :context-route-id="$contextRouteId"
    />
    <livewire:accounting.expenses.update-expense-modal wire:key="update-expense-modal"
        :context-user-id="$contextUserId"
        :context-route-id="$contextRouteId"
    />
    <livewire:accounting.expenses.view-expense-modal wire:key="view-expense-modal"/>
    <livewire:accounting.expenses.delete-expense-modal wire:key="delete-expense-modal"/>
</div>
