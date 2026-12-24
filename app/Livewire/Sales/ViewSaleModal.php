<?php

namespace App\Livewire\Sales;

use App\Models\Sale;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;

class ViewSaleModal extends Component
{
    public bool $showViewModal = false;
    public ?Sale $selectedSale = null;

    public $listeners = [
        'open-view-sale-modal' => 'openViewModal',
    ];

    public function mount() {}

    public function openViewModal(int $saleId)
    {
        $this->selectedSale = Sale::with(['productList.product', 'customer', 'route', 'user'])
            ->withTrashed()
            ->findOrFail($saleId);
        Gate::authorize('view', $this->selectedSale);
        $this->showViewModal = true;
        session()->forget(['error', 'message']);
    }

    public function render()
    {
        return view('livewire.sales.view-sale-modal');
    }
}
