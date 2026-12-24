<?php

namespace App\Policies;

use App\Models\Route;
use App\Models\User;

class RoutePolicy
{
    public function view(User $user, Route $route): bool
    {
        return $this->isBackOffice($user) || $this->isCarrierOf($user, $route);
    }

    /** Register sales and expenses on the route. */
    public function operate(User $user, Route $route): bool
    {
        return $this->isBackOffice($user)
            || ($this->isCarrierOf($user, $route) && $route->isActive());
    }

    private function isBackOffice(User $user): bool
    {
        return $user->isAdmin() || $user->isCoordinator();
    }

    private function isCarrierOf(User $user, Route $route): bool
    {
        return $user->isCarrier() && (int) $route->carrier_id === (int) $user->id;
    }
}
