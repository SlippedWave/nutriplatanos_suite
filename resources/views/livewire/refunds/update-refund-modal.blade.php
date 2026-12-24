<flux:modal wire:model="showUpdateModal"
    class="space-y-6 border-0 bg-background! mx-auto w-full max-w-[96vw] sm:max-w-md md:max-w-lg lg:max-w-2xl p-3 sm:p-4 rounded-none sm:rounded-xl overflow-y-auto max-h-[90vh]">
    <flux:heading size="lg" class="font-semibold text-primary-600!">{{ __('Actualizar devolución') }}</flux:heading>

    @if ($selectedRefund && $selectedSale)
        <form wire:submit.prevent="updateRefund" class="space-y-4">
            @include('livewire.refunds.partials.form', ['formKey' => 'update-refund-' . $selectedRefund->id])

            <div class="flex flex-col sm:flex-row justify-end gap-2 sm:gap-3 pt-4">
                <flux:button wire:click="$set('showUpdateModal', false)" variant="outline" class="w-full sm:w-auto">
                    {{ __('Cancelar') }}
                </flux:button>
                <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="updateRefund"
                    class="w-full sm:w-auto">
                    {{ __('Actualizar devolución') }}
                </flux:button>
            </div>
        </form>
    @endif
</flux:modal>
