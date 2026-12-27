<flux:modal wire:model="showCreateModal" class="space-y-4 border-0 bg-background!">
    <div class="flex items-center justify-between">
        <flux:heading size="lg">{{ __('Crear Nuevo Usuario') }}</flux:heading>
    </div>

    <form wire:submit="createUser" class="space-y-4">
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <flux:field>
                <flux:input wire:model="name" label="{{ __('Nombre completo') }}" required class="text-[var(--color-text)]!" />
            </flux:field>
            <flux:field>
                <flux:input wire:model="email" label="{{ __('Correo electrónico') }}" required class="text-[var(--color-text)]!" />
            </flux:field>
            <flux:field>
                <flux:input wire:model="phone" label="{{ __('Teléfono') }}" class="text-[var(--color-text)]!" />
            </flux:field>
            <flux:field>
                <flux:select wire:model="role" label="{{ __('Rol') }}" required class="text-[var(--color-text)]!">
                    @foreach (App\Models\User::ROLES as $value => $label)
                        <option value="{{ $value }}">{{ __($label) }}</option>
                    @endforeach
                </flux:select>
            </flux:field>
            <flux:field>
                <flux:input wire:model="curp" label="{{ __('CURP') }}" required class="text-[var(--color-text)]!" />
            </flux:field>
            <flux:field>
                <flux:input wire:model="rfc" label="{{ __('RFC') }}" required class="text-[var(--color-text)]!" />
            </flux:field>
        </div>

        <flux:textarea wire:model="address" label="{{ __('Dirección') }}" rows="2" class="text-[var(--color-text)]!" />
        <flux:field x-show="$wire.role === 'carrier'">
            <flux:label>{{ __('Meta de ventas del mes') }}</flux:label>
            <flux:description>{{ __('Opcional, para transportistas. Se compara con lo vendido en sus rutas.') }}</flux:description>
            <flux:input wire:model="monthly_sales_goal" type="number" min="0" step="0.01" class="text-[var(--color-text)]!" />
            <flux:error name="monthly_sales_goal" />
        </flux:field>

        <flux:field>
            <flux:textarea wire:model="notes" label="{{ __('Notas') }}"
            placeholder="{{ __('Notas adicionales sobre el usuario') }}" rows="3"
            class="text-[var(--color-text)]!" />
        </flux:field>

        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
            <flux:input wire:model="emergency_contact" label="{{ __('Contacto de emergencia') }}" class="text-[var(--color-text)]!" />
            <flux:input wire:model="emergency_contact_phone" label="{{ __('Teléfono de emergencia') }}" class="text-[var(--color-text)]!" />
            <flux:input wire:model="emergency_contact_relationship" label="{{ __('Relación') }}" class="text-[var(--color-text)]!" />
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <flux:input wire:model="password" type="password" label="{{ __('Contraseña') }}"  class="text-[var(--color-text)]!" />
            <flux:input wire:model="password_confirmation" type="password" label="{{ __('Confirmar contraseña') }}"  class="text-[var(--color-text)]!" />
        </div>

        <flux:checkbox wire:model="active" label="{{ __('Usuario activo') }}" />

        <div class="flex justify-end gap-3 pt-4">
            <flux:button variant="outline" wire:click="$set('showCreateModal', false)">{{ __('Cancelar') }}</flux:button>
            <flux:button type="submit" variant="primary">{{ __('Crear Usuario') }}</flux:button>
        </div>
    </form>
</flux:modal>