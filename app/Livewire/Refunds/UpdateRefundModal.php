<?php

namespace App\Livewire\Refunds;

use App\Models\Refund;
use App\Models\Sale;
use App\Services\RefundService;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\MessageBag;
use Livewire\Component;

class UpdateRefundModal extends Component
{
    public bool $showUpdateModal = false;

    public ?Refund $selectedRefund = null;
    public ?Sale $selectedSale = null;

    public $refunded_amount = null;
    public array $refund_products = [];
    public string $refund_method = 'discount';
    public string $settlement_method = '';
    public string $reason = '';
    public ?string $errorMessage = null;

    protected RefundService $refundService;

    protected $listeners = [
        'open-update-refund-modal' => 'openUpdateRefundModal',
    ];

    public function boot()
    {
        $this->refundService = app(RefundService::class);
    }

    public function openUpdateRefundModal(int $refund_id)
    {
        $refund = Refund::with('productList')->findOrFail($refund_id);
        $sale = Sale::with(['customer', 'productList'])->findOrFail($refund->sale_id);
        Gate::authorize('refund', $sale);

        $this->resetValidation();
        $this->errorMessage = null;
        $this->selectedRefund = $refund;
        $this->selectedSale = $sale;
        $this->refunded_amount = $refund->refunded_amount;
        $this->refund_method = $refund->refund_method;
        $this->settlement_method = $refund->settlement_method ?? '';
        $this->reason = $refund->reason;

        $lines = $refund->productList->isNotEmpty() ? $refund->productList : $sale->productList;
        $this->refund_products = $lines->map(fn ($line) => [
            'product_id' => $line->product_id,
            'quantity' => $line->quantity,
            'price_per_unit' => $line->price_per_unit,
        ])->all();
        $this->showUpdateModal = true;
    }

    public function updateRefund(): void
    {
        if (!$this->selectedRefund) {
            return;
        }

        $this->resetValidation();
        $this->errorMessage = null;

        $response = $this->refundService->updateRefund($this->selectedRefund, [
            'refund_method' => $this->refund_method,
            'refunded_amount' => $this->refunded_amount,
            'settlement_method' => $this->settlement_method ?: null,
            'reason' => $this->reason,
            'products' => array_values(array_filter($this->refund_products, fn ($line) => !empty($line['product_id']))),
        ]);

        if (!$response['success']) {
            $this->errorMessage = $response['message'];
            $this->setErrorBag(new MessageBag($response['validation-errors'] ?? []));
            return;
        }

        $this->dispatch('refunds-info-updated');
        $this->dispatch('show-message-banner', [
            'text' => $response['message'],
            'type' => 'success',
            'duration' => 8000,
            'bannerId' => 'sales',
        ]);
        $this->showUpdateModal = false;
    }

    public function render()
    {
        return view('livewire.refunds.update-refund-modal', [
            'refund_methods' => Refund::REFUND_METHODS,
            'settlement_methods' => Refund::SETTLEMENT_METHODS,
        ]);
    }
}
