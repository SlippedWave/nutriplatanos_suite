<?php

namespace App\Livewire\Sales;

use App\Models\Customer;
use App\Models\Route;
use App\Models\Sale;
use App\Services\SaleService;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\MessageBag;
use Livewire\Component;

class UpdateSaleModal extends Component
{
    public bool $showUpdateModal = false;

    public ?Sale $selectedSale = null;
    public ?int $contextRouteId = null;
    public ?int $contextCustomerId = null;

    // Form fields
    public $customer_id = null;
    public $route_id = null;
    public $notes = '';
    public $saleProducts = [];
    public int $box_balance_delivered = 0;
    public int $box_balance_returned = 0;

    protected SaleService $saleService;

    protected $messages = [
        'customer_id.required' => 'El cliente es obligatorio.',
        'customer_id.exists' => 'El cliente seleccionado no es válido.',
        'route_id.required' => 'La ruta es obligatoria.',
        'route_id.exists' => 'La ruta seleccionada no es válida.',
        'saleProducts.*.product_id.required' => 'Debe seleccionar un producto.',
        'saleProducts.*.product_id.exists' => 'El producto seleccionado no es válido.',
        'saleProducts.*.quantity.required' => 'La cantidad es obligatoria.',
        'saleProducts.*.quantity.integer' => 'La cantidad debe ser un número entero.',
        'saleProducts.*.quantity.min' => 'La cantidad debe ser mayor que 0.',
        'saleProducts.*.price_per_unit.required' => 'El precio unitario es obligatorio.',
        'saleProducts.*.price_per_unit.numeric' => 'El precio unitario debe ser un número.',
        'saleProducts.*.price_per_unit.min' => 'El precio unitario debe ser mayor que 0.',
    ];

    protected $listeners = [
        'open-update-sale-modal' => 'openUpdateSaleModal',
    ];

    public function boot()
    {
        $this->saleService = app(SaleService::class);
    }

    public function mount(?int $contextRouteId = null, ?int $contextCustomerId = null)
    {
        $this->contextRouteId = $contextRouteId;
        $this->contextCustomerId = $contextCustomerId;

        $this->route_id = $contextRouteId;
        $this->customer_id = $contextCustomerId;
    }

    public function openUpdateSaleModal($saleId)
    {
        $sale = Sale::findOrFail($saleId);
        Gate::authorize('update', $sale);

        $this->selectedSale = $sale;
        $this->customer_id = $this->selectedSale->customer_id;
        $this->route_id = $this->selectedSale->route_id;

        $this->notes = '';
        $this->box_balance_delivered = $this->selectedSale->boxes_delivered ?? 0;
        $this->box_balance_returned  = $this->selectedSale->boxes_returned  ?? 0;
        $this->saleProducts = $this->selectedSale->productList->map(function ($detail) {
            return [
                'product_id' => $detail->product_id,
                'quantity' => $detail->quantity,
                'price_per_unit' => $detail->price_per_unit,
                ];
                })->toArray();
        $this->resetValidation();
        $this->showUpdateModal = true;
    }

    public function clearErrorsForModal()
    {
        session()->forget(['error', 'message']);
    }

    public function updateSale()
    {
        try {
            $response = $this->saleService->updateSale($this->selectedSale, $this->getFormData());

            $success = $response['success'] ?? false;
            $message = $response['message'] ?? ($success
                ? 'Venta actualizada exitosamente'
                : 'Error al actualizar la venta');
            $type = $success ? 'success' : ($response['type'] ?? 'exception');

            $this->dispatch('show-message-banner', [
                'text' => $message,
                'type' => $type,
                'duration' => 5000,
                'bannerId' => 'sales',
            ]);

            if ($success) {
                $this->resetValidation();
                $this->dispatch('sales-info-updated');
                $this->showUpdateModal = false;
                return;
            }

            if (($type ?? 'exception') === 'validation-exception') {
                $this->setErrorBag(new MessageBag($response['validation-errors'] ?? []));
            }

            return;
        } catch (\Exception $e) {
            $this->dispatch('show-message-banner', [
                'text' => 'Ocurrió un error inesperado al actualizar la venta: ' . $e->getMessage(),
                'type' => 'exception',
                'duration' => 5000,
                'bannerId' => 'sales',
            ]);
        }
    }


    private function getFormData(): array
    {
        $selectedProducts = array_values(array_filter($this->saleProducts, fn($p) => !empty($p['product_id'])));

        return [
            'customer_id' => $this->customer_id,
            'route_id' => $this->route_id,
            'notes' => $this->notes,
            'products' => $selectedProducts,
            'box_balance_returned' => $this->box_balance_returned,
            'box_balance_delivered' => $this->box_balance_delivered,
        ];
    }

    public function render()
    {
        $sale = $this->selectedSale;

        // Keep the sale's own customer and route selectable even when inactive.
        return view('livewire.sales.update-sale-modal', [
            'customers' => $sale && !$this->contextCustomerId
                ? Customer::withTrashed()
                    ->where(fn ($q) => $q->where('active', true)->whereNull('deleted_at'))
                    ->orWhere('id', $sale->customer_id)
                    ->orderBy('name')->get(['id', 'name'])->toArray()
                : [],
            'routes' => $sale && !$this->contextRouteId
                ? Route::where('status', Route::STATUS_ACTIVE)->orWhere('id', $sale->route_id)->orderBy('title')->get()
                : [],
        ]);
    }
}
