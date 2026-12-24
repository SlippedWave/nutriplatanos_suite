<?php

namespace App\Policies;

use App\Models\Expense;
use App\Models\User;

class ExpensePolicy
{
    public function __construct(private RoutePolicy $routes) {}

    public function update(User $user, Expense $expense): bool
    {
        return $expense->route
            ? $this->routes->operate($user, $expense->route)
            : ! $user->isCarrier();
    }

    public function delete(User $user, Expense $expense): bool
    {
        return $this->update($user, $expense);
    }
}
