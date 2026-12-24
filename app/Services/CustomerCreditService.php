<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\CustomerCredit;
use App\Models\Refund;
use App\Models\SalePayment;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class CustomerCreditService
{
    /**
     * Append a movement to the customer's credit ledger. Must run inside a
     * transaction: the customer row is locked so two simultaneous operations
     * cannot spend the same credit.
     */
    public function record(
        int $customerId,
        float $amount,
        string $reason,
        ?Refund $refund = null,
        ?SalePayment $payment = null,
        string $errorKey = 'amount',
    ): void {
        $amount = round($amount, 2);
        if ($amount === 0.0) {
            return;
        }

        $customer = Customer::withTrashed()->lockForUpdate()->findOrFail($customerId);
        $balance = $customer->creditBalance();

        if ($amount < 0 && $balance + $amount < -0.001) {
            throw ValidationException::withMessages([
                $errorKey => 'El cliente solo tiene $' . number_format($balance, 2)
                    . ' de saldo a favor y esta operación requiere $' . number_format(abs($amount), 2) . '.',
            ]);
        }

        CustomerCredit::create([
            'customer_id' => $customerId,
            'user_id' => Auth::id(),
            'refund_id' => $refund?->id,
            'sale_payment_id' => $payment?->id,
            'amount' => $amount,
            'reason' => $reason,
        ]);
    }
}
