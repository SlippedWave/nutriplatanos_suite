<?php

namespace App\Policies;

use App\Models\SalePayment;
use App\Models\User;

class SalePaymentPolicy
{
    /** Admins always; carriers only their own payments from the last 24 hours. */
    public function update(User $user, SalePayment $payment): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        return $user->isCarrier()
            && (int) $payment->user_id === (int) $user->id
            && $payment->created_at->gt(now()->subDay());
    }

    public function delete(User $user, SalePayment $payment): bool
    {
        return $this->update($user, $payment);
    }
}
