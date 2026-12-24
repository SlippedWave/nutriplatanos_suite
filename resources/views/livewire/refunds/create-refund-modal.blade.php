<flux:modal wire:model="showCreateModal"
    class="space-y-6 border-0 bg-background! mx-auto w-full max-w-[96vw] sm:max-w-md md:max-w-lg lg:max-w-2xl p-3 sm:p-4 rounded-none sm:rounded-xl overflow-y-auto max-h-[90vh]">
    <flux:heading size="lg" class="font-semibold text-primary-600!">{{ __('Registrar devolución') }}</flux:heading>

    @if ($selectedSale)
        <form wire:submit.prevent="createRefund" class="space-y-4">
            @include('livewire.refunds.partials.form', ['formKey' => 'create-refund-' . $selectedSale->id])

            <div class="flex flex-col sm:flex-row justify-end gap-2 sm:gap-3 pt-4">
                <flux:button wire:click="$set('showCreateModal', false)" variant="outline" class="w-full sm:w-auto">
                    {{ __('Cancelar') }}
                </flux:button>
                <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="createRefund"
                    class="w-full sm:w-auto">
                    {{ __('Registrar devolución') }}
                </flux:button>
            </div>
        </form>
    @endif
</flux:modal>
