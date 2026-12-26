<flux:modal wire:model="showCreateModal" class="space-y-4 border-0 bg-background!">
    <div class="flex items-center justify-between">
        <flux:heading size="lg">{{ __('Crear Cliente') }}</flux:heading>
    </div>

    <form wire:submit.prevent="createCustomer" class="space-y-4">
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <flux:field>
                <flux:input wire:model="name" label="{{ __('Nombre completo') }}" required class="text-[var(--color-text)]!" />
            </flux:field>
            <flux:field>
                <flux:input wire:model="email" type="email" label="{{ __('Correo electrónico') }}" required class="text-[var(--color-text)]!" />
            </flux:field>
            <flux:field>
                <flux:input wire:model="phone" label="{{ __('Teléfono') }}" class="text-[var(--color-text)]!" />
            </flux:field>
             <flux:field>
                <flux:input wire:model="rfc" label="{{ __('RFC') }}" required class="text-[var(--color-text)]!" />
            </flux:field>
        </div>
        <flux:textarea wire:model="address" label="{{ __('Dirección') }}" rows="2" class="text-[var(--color-text)]!" />
        <flux:field>
            <flux:label>{{ __('Días de crédito') }}</flux:label>
            <flux:description>{{ __('Opcional. Días para pagar después de la venta; 0 es de contado. Vacío: no se marca como vencido.') }}</flux:description>
            <flux:input wire:model="payment_term_days" type="number" min="0" max="365" class="text-[var(--color-text)]!" />
            <flux:error name="payment_term_days" />
        </flux:field>

        <flux:field>
            <flux:textarea wire:model="notes" label="{{ __('Notas adicionales') }}" class="text-[var(--color-text)]!" />
        </flux:field>
        
        <flux:checkbox wire:model="active" label="{{ __('Cliente activo') }}" />

        <div class="flex justify-end gap-3 pt-4">
            <flux:button variant="ghost" wire:click="$set('showCreateModal', false)">{{ __('Cancelar') }}</flux:button>
            <flux:button type="submit" variant="primary">{{ __('Crear Cliente') }}</flux:button>
        </div>
    </form>
</flux:modal>


