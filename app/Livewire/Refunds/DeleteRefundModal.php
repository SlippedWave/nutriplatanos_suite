<?php

namespace App\Livewire\Refunds;

use App\Models\Refund;
use App\Services\RefundService;
use Livewire\Component;

class DeleteRefundModal extends Component
{
    public bool $showDeleteModal = false;
    public ?Refund $selectedRefund = null;
    public ?string $errorMessage = null;

    protected RefundService $refundService;

    protected $listeners = [
        'open-delete-refund-modal' => 'openDeleteRefundModal',
    ];

    public function boot()
    {
        $this->refundService = app(RefundService::class);
    }

    public function openDeleteRefundModal(int $refund_id)
    {
        $this->errorMessage = null;
        $this->selectedRefund = Refund::findOrFail($refund_id);
        $this->showDeleteModal = true;
    }

    public function deleteRefund(): void
    {
        if (!$this->selectedRefund) {
            return;
        }

        $response = $this->refundService->deleteRefund($this->selectedRefund->id);

        if (!$response['success']) {
            $this->errorMessage = $response['message'];
            return;
        }

        $this->dispatch('refunds-info-updated');
        $this->dispatch('show-message-banner', [
            'text' => $response['message'],
            'type' => 'success',
            'duration' => 5000,
            'bannerId' => 'sales',
        ]);
        $this->selectedRefund = null;
        $this->showDeleteModal = false;
    }

    public function render()
    {
        return view('livewire.refunds.delete-refund-modal');
    }
}
