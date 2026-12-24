<?php

namespace App\Policies;

use App\Models\Sale;
use App\Models\User;

class SalePolicy
{
    public function __construct(private RoutePolicy $routes) {}

    public function view(User $user, Sale $sale): bool
    {
        // The route may be soft-deleted; back office can still see its sales.
        return $sale->route
            ? $this->routes->view($user, $sale->route)
            : ! $user->isCarrier();
    }

    public function update(User $user, Sale $sale): bool
    {
        return $sale->route
            ? $this->routes->operate($user, $sale->route)
            : ! $user->isCarrier();
    }

    public function delete(User $user, Sale $sale): bool
    {
        return $this->update($user, $sale);
    }

    /** Payments and returns often arrive after the route was closed. */
    public function collect(User $user, Sale $sale): bool
    {
        return $this->view($user, $sale);
    }

    public function refund(User $user, Sale $sale): bool
    {
        return $this->view($user, $sale);
    }
}
