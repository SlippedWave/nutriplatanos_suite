<?php

use Livewire\Volt\Component;
use Livewire\Attributes\On;

new class extends Component {};
?>

<section class="w-full max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
    <x-welcome-section welcome-message="Gestiona los recursos del negocio desde aquí." />

    <x-card title="Cámaras" description="Cámaras disponibles" icon="home-modern">
        <livewire:alerts.message-banner banner-id="cameras" />
        <livewire:resources.cameras.tables.cameras-table />
    </x-card>

    <x-card title="Productos" description="Productos disponibles para la venta" icon="cube" class="mt-6">
        <livewire:alerts.message-banner banner-id="products" />
        <livewire:resources.products.tables.products-table />
    </x-card>
</section>
