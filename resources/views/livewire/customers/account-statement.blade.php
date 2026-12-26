<div class="mt-8 space-y-4">
    <h3 class="text-lg font-medium text-gray-900">Estado de Cuenta</h3>

    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <x-stat-card label="Deuda pendiente" :value="'$' . number_format($debt, 2)" icon="exclamation-circle" :tone="$debt > 0 ? 'danger' : 'neutral'" />
        <x-stat-card label="Saldo a favor disponible" :value="'$' . number_format($credit, 2)" icon="wallet" :tone="$credit > 0 ? 'success' : 'neutral'" />
    </div>

    <div class="surface overflow-x-auto">
        <table class="min-w-full divide-y divide-gray-200 text-sm">
            <thead class="bg-gray-50">
                <tr>
                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Fecha</th>
                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Movimiento</th>
                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Venta</th>
                    <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">Monto</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200">
                @forelse ($movements as $movement)
                    <tr>
                        <td class="px-4 py-3 whitespace-nowrap text-gray-500">{{ $movement['date']->toLocal()->format('d/m/Y H:i') }}</td>
                        <td class="px-4 py-3 text-gray-900">{{ $movement['detail'] }}</td>
                        <td class="px-4 py-3 text-gray-500">#{{ $movement['sale_id'] }}</td>
                        <td class="px-4 py-3 whitespace-nowrap text-right font-medium {{ $movement['type'] === 'sale' ? 'text-gray-900' : 'text-success-700' }}">
                            {{ $movement['type'] === 'sale' ? '' : '−' }}${{ number_format($movement['amount'], 2) }}
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="4" class="px-4 py-3 text-center text-gray-500">Sin movimientos registrados.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($hasMore)
        <flux:button size="sm" variant="outline" wire:click="showMore">{{ __('Ver más') }}</flux:button>
    @endif
</div>
