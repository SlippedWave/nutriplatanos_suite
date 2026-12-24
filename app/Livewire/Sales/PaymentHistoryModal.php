<?php

namespace App\Livewire\Sales;

use App\Models\Sale;
use App\Services\SalePaymentService;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;

class PaymentHistoryModal extends Component
{
    public bool $showPaymentHistoryModal = false;
    public ?Sale $selectedSale = null;
    public ?string $errorMessage = null;

    public $listeners = [
        'open-payment-history-modal' => 'openPaymentHistoryModal',
    ];

    public function openAddPaymentModal()
    {
        $this->showPaymentHistoryModal = false;
        $this->dispatch('open-add-payment-modal', $this->selectedSale->id);
    }

    public function openPaymentHistoryModal(int $saleId)
    {
        $sale = Sale::with(['payments.user', 'payments.route', 'productList'])->findOrFail($saleId);
        Gate::authorize('view', $sale);

        $this->selectedSale = $sale;
        $this->errorMessage = null;
        $this->showPaymentHistoryModal = true;
        session()->forget(['error', 'message']);
    }

    public function deletePayment(int $paymentId, SalePaymentService $payments)
    {
        $payment = $this->selectedSale?->payments()->find($paymentId);
        if (!$payment) {
            return;
        }

        $response = $payments->deletePayment($payment);
        if (!$response['success']) {
            $this->errorMessage = $response['message'];
            return;
        }

        $this->showPaymentHistoryModal = false;
        $this->dispatch('sales-info-updated');
        $this->dispatch('show-message-banner', [
            'text' => $response['message'],
            'type' => 'success',
            'duration' => 5000,
            'bannerId' => 'sales',
        ]);
    }

    public function render()
    {
        return view('livewire.sales.payment-history-modal');
    }
}
