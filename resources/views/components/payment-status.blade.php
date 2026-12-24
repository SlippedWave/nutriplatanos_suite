@props(['status'])

@php
    [$tone, $label] = match ($status) {
        'pending' => ['warning', 'Pendiente'],
        'partial' => ['info', 'Parcial'],
        'paid' => ['success', 'Pagado'],
        'cancelled' => ['danger', 'Cancelado'],
        default => ['neutral', $status],
    };
@endphp

<x-badge :tone="$tone" {{ $attributes }}>{{ $label }}</x-badge>
