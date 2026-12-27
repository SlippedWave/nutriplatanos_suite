<flux:modal wire:model="showCreateModal"
    class="space-y-6 border-0 bg-background! mx-auto w-full max-w-[96vw] sm:max-w-md md:max-w-lg lg:max-w-2xl p-4 sm:p-6 rounded-none sm:rounded-2xl overflow-y-auto max-h-[90vh]">
    <div class="flex items-center justify-between">
        <flux:heading size="lg" class="font-semibold">{{ __('Crear nuevo producto') }}
        </flux:heading>
    </div>

    <div class="space-y-4">
        <form wire:submit.prevent="createProduct">
            <div class="surface-muted p-4">
                <h4 class="font-semibold">{{ __('Datos del producto') }}</h4>
                <div class="flex flex-col space-y-2">
                    <flux:field>
                        <flux:input wire:model="name" label="{{ __('Nombre') }}" type="text"
                            placeholder="Nombre del producto" class="text-[var(--color-text)]!" />
                        </flux:field>
                    <flux:field>
                        <flux:textarea wire:model="description" label="{{ __('Descripción') }}" type="text"
                            placeholder="Describe el producto" class="text-[var(--color-text)]!" />
                    </flux:field>
                    <flux:field>
                        <flux:label>{{ __('Costo de compra') }}</flux:label>
                        <flux:description>{{ __('Opcional. Lo que pagas por unidad; sirve para calcular el margen de las ventas nuevas.') }}</flux:description>
                        <flux:input wire:model="cost" type="number" min="0" step="0.01" class="text-[var(--color-text)]!" />
                        <flux:error name="cost" />
                    </flux:field>
                </div>
                <div class="flex justify-end mt-4">
                    <flux:button type="submit"
                        variant="primary"
                        wire:loading.attr="disabled"
                        wire:target="createProduct"
                        class="w-full sm:w-auto">
                        <span wire:loading.remove wire:target="createProduct">{{ __('Crear') }}</span>
                        <span wire:loading wire:target="createProduct">Creando...</span>
                    </flux:button>
                </div>
            </div>
        </form>
    </div>
</flux:modal>
