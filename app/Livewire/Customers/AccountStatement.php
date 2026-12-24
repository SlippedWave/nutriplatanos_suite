<?php

namespace App\Livewire\Customers;

use App\Models\Customer;
use App\Services\CustomerAccountService;
use Livewire\Attributes\Locked;
use Livewire\Component;

class AccountStatement extends Component
{
    #[Locked]
    public int $customerId;

    public int $limit = 10;

    protected $listeners = [
        'sales-info-updated' => '$refresh',
        'refunds-info-updated' => '$refresh',
    ];

    public function showMore(): void
    {
        $this->limit += 20;
    }

    public function render(CustomerAccountService $account)
    {
        $customer = Customer::withTrashed()->findOrFail($this->customerId);
        // One extra row tells whether there is more to show.
        $movements = $account->movements($customer, $this->limit + 1);

        return view('livewire.customers.account-statement', [
            'debt' => $customer->pendingAmount(),
            'credit' => $customer->creditBalance(),
            'hasMore' => $movements->count() > $this->limit,
            'movements' => $movements->take($this->limit),
        ]);
    }
}
