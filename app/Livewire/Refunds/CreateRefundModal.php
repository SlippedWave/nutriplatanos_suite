<?php

namespace App\Livewire\Refunds;

use App\Models\Refund;
use App\Models\Sale;
use App\Services\RefundService;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\MessageBag;
use Livewire\Component;

class CreateRefundModal extends Component
{
    public bool $showCreateModal = false;

    public ?Sale $selectedSale = null;
    public $refunded_amount = null;
    public string $reason = '';
    public array $refund_products = [];
    public string $refund_method = 'discount';
    public string $settlement_method = '';
    public ?string $errorMessage = null;

    protected RefundService $refundService;

    protected $listeners = [
        'open-create-refund-modal' => 'openCreateRefundModal',
    ];

    public function boot()
    {
        $this->refundService = app(RefundService::class);
    }

    public function openCreateRefundModal(int $sale_id)
    {
        $sale = Sale::with(['customer', 'productList'])->findOrFail($sale_id);
        Gate::authorize('refund', $sale);

        $this->reset(['refunded_amount', 'reason', 'settlement_method', 'errorMessage']);
        $this->resetValidation();
        $this->selectedSale = $sale;
        // A fully paid sale has no debt to discount: only a return makes sense.
        $this->refund_method = $sale->remaining_balance > 0.01 ? 'discount' : 'product';
        // Start from what was sold; the user lowers quantities or removes lines.
        $this->refund_products = $sale->productList->map(fn ($line) => [
            'product_id' => $line->product_id,
            'quantity' => $line->quantity,
            'price_per_unit' => $line->price_per_unit,
        ])->all();
        $this->showCreateModal = true;
    }

    public function createRefund()
    {
        if (!$this->selectedSale) {
            return;
        }

        $this->resetValidation();
        $this->errorMessage = null;

        $response = $this->refundService->createRefund([
            'sale_id' => $this->selectedSale->id,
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
        $this->showCreateModal = false;
    }

    public function render()
    {
        return view('livewire.refunds.create-refund-modal', [
            'refund_methods' => Refund::REFUND_METHODS,
            'settlement_methods' => Refund::SETTLEMENT_METHODS,
        ]);
    }
}
