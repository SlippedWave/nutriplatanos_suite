<?php

use App\Models\Customer;
use App\Models\Camera;
use App\Models\Sale;
use App\Models\Route;

$activeCustomers = Customer::where('active', true)->count();
$monthlyGrossRevenue = Sale::whereMonth('created_at', now()->month)->sum('paid_amount');
$activeRoutes = Route::where('status', 'active')->count();
$completedRoutes = Route::where('status', 'completed')->where('updated_at', '>=', now()->startOfWeek())->count();

?>

<x-layouts.app :title="__('Panel de Control - Nutriplatanos')">
    <div class="flex h-full w-full flex-1 flex-col gap-4 rounded-xl">
        <x-welcome-section welcome-message="Gestiona los recursos del negocio desde una sola plataforma. Aquí podrás ver un resumen de tu negocio, administrar productos, clientes y ventas." />

        @php($seesBusiness = in_array(auth()->user()->role, ['admin', 'coordinator']))

        <!-- Quick Stats -->
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @if ($seesBusiness)
                <x-stat-card label="Clientes activos" :value="$activeCustomers" icon="user-group" tone="info" :href="route('customers.index')" />
            @endif

            <x-stat-card label="Cámaras disponibles" :value="Camera::count()" icon="home-modern" tone="neutral" />

            <x-stat-card :label="$seesBusiness ? 'Ganancias brutas del mes' : 'Ganancias brutas de rutas'"
                :value="'$' . number_format($seesBusiness ? $monthlyGrossRevenue : auth()->user()->sales()->whereMonth('created_at', now()->month)->sum('paid_amount'), 2)"
                icon="currency-dollar" tone="success" />

            <x-stat-card label="Rutas activas" :value="$activeRoutes" icon="truck" tone="primary" :href="route('routes.index')" />
            <x-stat-card label="Rutas completadas esta semana" :value="$completedRoutes" icon="check-circle" tone="neutral" :href="route('routes.history')" />
        </div>
    </div>
</x-layouts.app>
