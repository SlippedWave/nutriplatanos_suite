<?php

use Livewire\Volt\Component;
use Livewire\Attributes\On;

new class extends Component {
    public $dateFilter = 'all';

    public $totalExpensesAmount = 0;
    public $totalPaymentsAmount = 0;
    public $totalRefundsAmount = 0;

    public $netProfit = 0;

    #[On('expensesTotalUpdated')]
    public function onExpensesTotalUpdated($value) { $this->totalExpensesAmount = $value; $this->getNetProfit(); }

    #[On('paymentsTotalUpdated')]
    public function onPaymentsTotalUpdated($value) { $this->totalPaymentsAmount = $value; $this->getNetProfit(); }

    #[On('refundsTotalUpdated')]
    public function onRefundsTotalUpdated($value) { $this->totalRefundsAmount = $value; $this->getNetProfit(); }

    public function getNetProfit()
    {
        $this->netProfit = $this->totalPaymentsAmount - $this->totalRefundsAmount - $this->totalExpensesAmount;
    }
}; ?>

<section class="w-full max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
    <x-welcome-section welcome-message="Gestiona la contabilidad del negocio desde aquí." />

    <div class="mt-4">
        <flux:select wire:model.live="dateFilter" class="w-full sm:w-64">
            <option value="all">Todas las fechas</option>
            <option value="today">Hoy</option>
            <option value="week">Esta semana</option>
            <option value="month">Este mes</option>
        </flux:select>
    </div>

    @if($dateFilter !== 'all')
        <div class="mt-4 rounded-xl bg-info-50 p-3 ring-1 ring-inset ring-info-200">
            <div class="flex flex-col sm:flex-row sm:items-center gap-3">
                <div class="flex items-center text-info-700">
                    <flux:icon.calendar class="w-5 h-5 text-info-400 mr-2" />
                    <p class="text-sm">
                        <span class="font-medium">Filtro activo:</span>
                        @if($dateFilter === 'today')
                            Hoy ({{ \Carbon\Carbon::parse(now()->startOfDay()->toDateString())->format('d/m/Y') }})
                        @elseif($dateFilter === 'week')
                            Esta semana ({{ \Carbon\Carbon::parse(now()->startOfWeek()->toDateString())->format('d/m') }} - {{ \Carbon\Carbon::parse(now()->endOfWeek()->toDateString())->format('d/m/Y') }})
                        @elseif($dateFilter === 'month')
                            Este mes ({{ \Carbon\Carbon::parse(now()->startOfMonth()->toDateString())->format('M Y') }})
                        @endif
                    </p>
                </div>
               <div class="sm:ml-auto">
                    <button wire:click="$set('dateFilter', 'all')" class="text-info-600 hover:text-info-800 text-sm font-medium">
                        Limpiar filtro
                    </button>
                </div>
            </div>
        </div>
    @endif

    <div class="mt-6 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <x-stat-card id="payments-total" label="Total recibido (pagos)" :value="'$' . number_format($totalPaymentsAmount, 2)" icon="banknotes" tone="success" />
        <x-stat-card id="refunds-total" label="Devuelto en efectivo" :value="'$' . number_format($totalRefundsAmount, 2)" icon="arrow-uturn-left" tone="refund" />
        <x-stat-card id="expenses-total" label="Total gastado (gastos)" :value="'$' . number_format($totalExpensesAmount, 2)" icon="receipt-percent" tone="danger" />
        <x-stat-card id="net-profit" label="Utilidad neta" :value="'$' . number_format($netProfit, 2)" icon="scale" :tone="$netProfit >= 0 ? 'primary' : 'danger'" />
    </div>

    <div class="mt-6 space-y-6">
        <x-card title="Desglose de pagos" description="Lista de ingresos según el filtro seleccionado" icon="banknotes">
            <livewire:accounting.payments.tables.payments-table
                wire:key="payments-table"
                wire:model.live="dateFilter"
            />
        </x-card>

        <x-card title="Desglose de gastos" description="Registro de egresos según el filtro seleccionado" icon="receipt-percent">
            <livewire:alerts.message-banner wire:key="message-banner-expenses" banner-id="expenses" />
            <livewire:accounting.expenses.tables.expenses-table
                wire:key="expenses-table"
                wire:model.live="dateFilter"
                hideFilters="true"
            />
        </x-card>
    </div>
</section>
