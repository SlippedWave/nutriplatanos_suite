<flux:modal wire:model="showUpdateModal"
    class="space-y-4 border-0 bg-background! mx-auto w-full max-w-[96vw] sm:max-w-2xl md:max-w-3xl p-3 sm:p-4 rounded-none sm:rounded-xl overflow-y-auto max-h-[90vh]">
    <div class="flex items-center justify-between">
        <flux:heading size="lg">{{ __('Actualizar Venta') }}</flux:heading>
    </div>

    <livewire:alerts.message-banner wire:key="message-banner-sales" banner-id="sales" />

    @if ($selectedSale)
        <div class="space-y-6">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <!-- Customer Selection -->
                @if (!$contextCustomerId)
                    <x-searchable-select model="customer_id" label="{{ __('Cliente') }} *" :options="$customers"
                        wire:key="edit-customer-{{ $selectedSale->id }}" />
                @endif

                @if (!$contextRouteId)
                    <div>
                        <flux:label for="route_id">{{ __('Ruta') }} *</flux:label>
                        <flux:select wire:model="route_id" name="route_id" required>
                            <option value="">Seleccionar ruta...</option>
                            @foreach ($routes as $route)
                                <option value="{{ $route->id }}">{{ $route->title }}</option>
                            @endforeach
                        </flux:select>
                    </div>
                @endif
            </div>

            <p class="text-sm text-gray-500 bg-gray-50 rounded-lg p-3">
                Pagado: <strong>${{ number_format($selectedSale->paid_amount, 2) }}</strong>.
                Los pagos se agregan o eliminan desde los botones de pago de la tabla de ventas.
            </p>

            <!-- Products Section -->
            <livewire:sales.product-list-editor wire:key="edit-products-{{ $selectedSale->id }}" wire:model="saleProducts" />
            <flux:error name="products" />

            <!-- Box movements -->
            <div class="grid grid-cols-2 gap-4">
                <flux:field>
                    <flux:input wire:model="box_balance_delivered" label="{{ __('Cajas dejadas') }}" type="number"
                        min="0" class="text-[var(--color-text)]!" />
                    <flux:error name="box_balance_delivered" />
                </flux:field>
                <flux:field>
                    <flux:input wire:model="box_balance_returned" label="{{ __('Cajas recogidas') }}" type="number"
                        min="0" class="text-[var(--color-text)]!" />
                </flux:field>
            </div>

            <!-- Notes -->
            <div>
                <flux:label for="notes">{{ __('Notas') }}</flux:label>
                <flux:textarea wire:model="notes" name="notes" placeholder="Notas adicionales sobre la venta..."
                    rows="3" />
            </div>
        </div>

        <livewire:refunds.refund-visualizer wire:key="refund-visualizer"
            :sale_id="$selectedSale->id"
            :key="'refund-visualizer-' . $selectedSale->id"
        />
    @endif




    <div class="flex justify-end gap-3 pt-4 flex-col sm:flex-row">
        <flux:button wire:click="$set('showUpdateModal', false)" variant="outline" wire:loading.attr="disabled"
            wire:target="updateSale" class="w-full sm:w-auto">
            {{ __('Cancelar') }}
        </flux:button>

        <flux:button wire:click="updateSale" variant="primary" wire:loading.attr="disabled" wire:target="updateSale"
            class="w-full sm:w-auto">
            <span wire:loading.remove wire:target="updateSale">{{ __('Actualizar Venta') }}</span>
            <span wire:loading wire:target="updateSale">Actualizando...</span>
        </flux:button>
    </div>
</flux:modal>
