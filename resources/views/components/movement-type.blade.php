@props(['type'])

@php
    $tone = [
        'warehouse_to_route' => 'info',
        'route_to_warehouse' => 'success',
        'route_to_route' => 'warning',
    ][$type] ?? 'neutral';
@endphp

<x-badge :tone="$tone" {{ $attributes }}>{{ \App\Models\BoxMovement::MOVEMENT_TYPES[$type] ?? $type }}</x-badge>
