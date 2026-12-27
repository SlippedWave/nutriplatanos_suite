<?php

use Livewire\Volt\Component;
use App\Models\Customer;
use Livewire\Attributes\On;

new class extends Component {
    public $customer;

    #[On('box-balance-adjustment-saved')]
    public function refreshCustomer(): void
    {
        $this->customer = $this->customer->fresh();
    }

    public function mount()
    {
        $customerId = request()->route('customer');
        $this->customer = Customer::withTrashed()->findOrFail($customerId);
    }
}; ?>

<section class="w-full">
    <x-welcome-section welcome-message="Mostrando información de {{$customer->name}}" />
    <x-card class="mt-2">
        <dl class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
            <x-detail-item label="Nombre">{{ $customer->name }}</x-detail-item>
            @if($customer->email)
                <x-detail-item label="Correo electrónico">{{ $customer->email }}</x-detail-item>
            @endif
            @if($customer->phone)
                <x-detail-item label="Teléfono">{{ $customer->phone }}</x-detail-item>
            @endif
            @if($customer->address)
                <x-detail-item label="Dirección">{{ $customer->address }}</x-detail-item>
            @endif
            <x-detail-item label="Cliente desde">{{ $customer->created_at->toLocal()->format('d/m/Y') }}</x-detail-item>
            @if($customer->payment_term_days !== null)
                <x-detail-item label="Días de crédito">{{ $customer->payment_term_days === 0 ? 'De contado' : $customer->payment_term_days . ' días' }}</x-detail-item>
            @endif
            <x-detail-item label="Saldo de cajas">
                {{ $customer->getBoxBalance() }}
                <button
                    type="button"
                    wire:click="$dispatch('open-box-balance-adjustment-modal', { customerId: {{ $customer->id }} })"
                    class="ml-2 text-primary-700 hover:underline"
                >
                    {{ __('Ajuste manual') }}
                </button>
            </x-detail-item>
        </dl>
    </x-card>



    @livewire('notes.notes-displayer', ['notable_type' => Customer::class, 'notable_id' => $customer->id], key('notes-displayer'))

    <livewire:customers.create-box-balance-adjustment-modal wire:key="create-box-balance-adjustment-modal" />

    <livewire:customers.account-statement wire:key="account-statement" :customer-id="$customer->id" />

    <!-- Sales History Section -->
    <div class="mt-8">
        <h3 class="text-lg font-medium text-gray-900 mb-4">Historial de Ventas</h3>
        @livewire('sales.tables.sales-table', ['customer_id' => $customer->id], key('sales-table'))
    </div>
</section>

