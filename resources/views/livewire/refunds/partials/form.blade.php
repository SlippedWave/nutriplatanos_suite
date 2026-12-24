{{-- Shared by the create and update refund modals. Expects: $selectedSale, $formKey --}}
<x-modal-error :message="$errorMessage" />

<div class="bg-gray-50 rounded-lg p-4 grid grid-cols-2 gap-3 text-sm">
    <div class="col-span-2">
        <span class="text-gray-500">Cliente:</span>
        <span class="font-medium text-gray-900">{{ $selectedSale->customer->name ?? 'Cliente eliminado' }}</span>
    </div>
    <div>
        <span class="text-gray-500">Total de la venta:</span>
        <span class="font-medium text-gray-900">${{ number_format($selectedSale->productList->sum('total_price'), 2) }}</span>
    </div>
    <div>
        <span class="text-gray-500">Pagado:</span>
        <span class="font-medium text-gray-900">${{ number_format($selectedSale->total_paid, 2) }}</span>
    </div>
</div>

<flux:field>
    <flux:select wire:model.live="refund_method" label="{{ __('Tipo') }}">
        @foreach ($refund_methods as $value => $label)
            <option value="{{ $value }}">{{ $label }}</option>
        @endforeach
    </flux:select>
</flux:field>

@if ($refund_method === 'product')
    <div>
        <p class="text-sm text-gray-500 mb-2">Ajusta las cantidades a lo que devolvió el cliente y quita los demás productos.</p>
        <livewire:sales.product-list-editor wire:model="refund_products" :key="$formKey" />
        <flux:error name="products" />
    </div>

    @if ($selectedSale->total_paid > 0)
        <flux:field>
            <flux:select wire:model="settlement_method" label="{{ __('¿Cómo se reintegra lo ya pagado?') }}">
                <option value="">Seleccionar...</option>
                @foreach ($settlement_methods as $value => $label)
                    <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </flux:select>
            <p class="text-xs text-gray-500">
                Primero se descuenta de lo que el cliente todavía debe; solo se reintegra el excedente.
            </p>
        </flux:field>
    @endif
@else
    <flux:field>
        <x-money-input wire:model="refunded_amount" label="{{ __('Monto del descuento') }}" required />
    </flux:field>
@endif

<flux:field>
    <flux:input wire:model="reason" label="{{ __('Razón') }}" required />
</flux:field>
