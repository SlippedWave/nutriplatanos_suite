<flux:modal wire:model="showViewModal"
    class="space-y-4 border-0 bg-background! mx-auto w-full max-w-[96vw] sm:max-w-xl md:max-w-2xl p-4 sm:p-6 rounded-none sm:rounded-2xl overflow-y-auto max-h-[90vh]">
    <div class="flex items-center justify-between">
        <flux:heading size="lg">{{ __('Detalles de la Venta') }}</flux:heading>
    </div>

    @if ($selectedSale)
        <div class="space-y-6">
            <!-- Sale Information -->
            <div class="surface-muted p-4">
                <h3 class="text-lg font-medium text-gray-900 mb-4">Información General</h3>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <span class="text-sm font-medium text-gray-500">Fecha de Venta:</span>
                        <p class="text-sm text-gray-900">{{ $selectedSale->created_at->toLocal()->format('d/m/Y H:i') }}</p>
                    </div>

                    <div>
                        <span class="text-sm font-medium text-gray-500">Cliente:</span>
                        <p class="text-sm text-gray-900">{{ $selectedSale->customer->name ?? 'Cliente eliminado' }}</p>
                        @if ($selectedSale->customer?->email)
                            <p class="text-xs text-gray-500">{{ $selectedSale->customer->email }}</p>
                        @endif
                    </div>

                    <div>
                        <span class="text-sm font-medium text-gray-500">Ruta:</span>
                        <p class="text-sm text-gray-900">{{ $selectedSale->route->title ?? 'Ruta eliminada' }}</p>
                    </div>

                    <div>
                        <span class="text-sm font-medium text-gray-500">Vendedor:</span>
                        <p class="text-sm text-gray-900">{{ $selectedSale->user->name ?? 'Usuario eliminado' }}</p>
                    </div>

                    <div>
                        <span class="text-sm font-medium text-gray-500">Estado de Pago:</span>
                        <div class="mt-1">
                            <x-payment-status :status="$selectedSale->payment_status" />
                        </div>
                    </div>

                    @if ($selectedSale->payment_status === 'partial' && $selectedSale->paid_amount > 0)
                        <div>
                            <span class="text-sm font-medium text-gray-500">Monto Pagado:</span>
                            <p class="text-sm text-gray-900">${{ number_format($selectedSale->paid_amount, 2) }}</p>
                        </div>
                    @endif

                    @if ($selectedSale->trashed())
                        <div>
                            <span class="text-sm font-medium text-gray-500">Estado:</span>
                            <div class="mt-1">
                                <x-badge tone="danger">Eliminada</x-badge>
                            </div>
                        </div>
                    @endif
                </div>
            </div>

            <!-- Products Section -->
            <div>
                <h3 class="text-lg font-medium text-gray-900 mb-4">Productos</h3>

                @if ($selectedSale->productList && $selectedSale->productList->count() > 0)
                    <div class="surface overflow-auto">
                        <table class="min-w-full divide-y divide-gray-300">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th
                                        class="px-3 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                        Producto
                                    </th>
                                    <th
                                        class="px-3 py-3 text-center text-xs font-medium text-gray-500 uppercase tracking-wider">
                                        Cantidad
                                    </th>
                                    <th
                                        class="px-3 py-3 text-center text-xs font-medium text-gray-500 uppercase tracking-wider">
                                        Precio Unitario
                                    </th>
                                    <th
                                        class="px-3 py-3 text-center text-xs font-medium text-gray-500 uppercase tracking-wider">
                                        Subtotal
                                    </th>
                                </tr>
                            </thead>
                            <tbody class="bg-white divide-y divide-gray-200">
                                @foreach ($selectedSale->productList as $detail)
                                    <tr>
                                        <td class="px-3 py-4 whitespace-nowrap">
                                            <div class="text-sm font-medium text-gray-900">
                                                {{ $detail->product->name ?? 'Producto eliminado' }}
                                            </div>
                                            @if ($detail->product?->description)
                                                <div class="text-sm text-gray-500">
                                                    {{ $detail->product->description }}
                                                </div>
                                            @endif
                                        </td>
                                        <td class="px-3 py-4 whitespace-nowrap text-center text-sm text-gray-900">
                                            {{ number_format($detail->quantity, 2) }}
                                        </td>
                                        <td class="px-3 py-4 whitespace-nowrap text-center text-sm text-gray-900">
                                            ${{ number_format($detail->price_per_unit, 2) }}
                                        </td>
                                        <td
                                            class="px-3 py-4 whitespace-nowrap text-center text-sm font-medium text-gray-900">
                                            ${{ number_format($detail->total_price, 2) }}
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                            <tfoot class="bg-gray-50">
                                <tr>
                                    <td colspan="3" class="px-3 py-3 text-right text-sm font-medium text-gray-900">
                                        Total de la Venta:
                                    </td>
                                    <td class="px-3 py-3 text-center text-sm font-bold text-gray-900">
                                        ${{ number_format($selectedSale->productList->sum('total_price'), 2) }}
                                    </td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                @else
                    <div class="text-center py-8">
                        <flux:icon.shopping-bag class="mx-auto h-12 w-12 text-gray-400" />
                        <h3 class="mt-2 text-sm font-medium text-gray-900">Sin productos</h3>
                        <p class="mt-1 text-sm text-gray-500">Esta venta no tiene productos asociados.</p>
                    </div>
                @endif
            </div>

            <!-- Summary -->
            <div class="surface-total p-4">
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4 text-center">
                    <div>
                        <div class="text-2xl font-bold text-gray-900">
                            {{ $selectedSale->productList->count() }}
                        </div>
                        <div class="text-sm text-gray-600">Productos</div>
                    </div>
                    <div>
                        <div class="text-2xl font-bold text-gray-900">
                            {{ number_format($selectedSale->productList->sum('quantity'), 2) }}
                        </div>
                        <div class="text-sm text-gray-600">Total Unidades</div>
                    </div>
                    <div>
                        <div class="text-2xl font-bold text-gray-900">
                            ${{ number_format($selectedSale->productList->sum('total_price'), 2) }}
                        </div>
                        <div class="text-sm text-gray-600">Total Venta</div>
                    </div>
                </div>
            </div>

            <!-- Refund Section -->
            <livewire:refunds.refund-visualizer
                :sale_id="$selectedSale->id"
                :allow-create="!$selectedSale->trashed()"
                :key="'refund-visualizer-' . $selectedSale->id"
            />

            <!-- Notes Section -->
            @if ($selectedSale->notes()->count() > 0)
                <div>
                    <h3 class="text-lg font-medium text-gray-900 mb-4">Notas</h3>
                    <div class="space-y-3">
                        @foreach ($selectedSale->notes()->latest()->get() as $note)
                            <div class="surface-muted p-3">
                                <div class="flex justify-between items-start">
                                    <p class="text-sm text-gray-900">{{ $note->content }}</p>
                                    <span class="text-xs text-gray-500 ml-2">
                                        {{ $note->created_at->toLocal()->format('d/m/Y H:i') }}
                                    </span>
                                </div>
                                @if ($note->user)
                                    <p class="text-xs text-gray-500 mt-1">
                                        Por: {{ $note->user->name }}
                                    </p>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>
    @endif

    <div class="flex justify-end gap-3 pt-4 flex-col sm:flex-row">
        <flux:button wire:click="$set('showViewModal', false)" variant="primary" class="w-full sm:w-auto">
            {{ __('Cerrar') }}
        </flux:button>
    </div>
</flux:modal>
