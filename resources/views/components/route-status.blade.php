@props(['status'])

@php
    [$tone, $label] = match ($status) {
        'active' => ['success', 'Activa'],
        'closed' => ['neutral', 'Cerrada'],
        'cancelled' => ['danger', 'Cancelada'],
        default => ['neutral', $status],
    };
@endphp

<x-badge :tone="$tone" {{ $attributes }}>{{ $label }}</x-badge>
