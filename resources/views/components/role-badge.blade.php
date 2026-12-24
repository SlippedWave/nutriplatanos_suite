@props(['role'])

@php
    [$tone, $label] = match ($role) {
        'admin' => ['primary', __('Administrador')],
        'coordinator' => ['success', __('Coordinador')],
        'carrier' => ['info', __('Transportista')],
        default => ['neutral', $role],
    };
@endphp

<x-badge :tone="$tone" {{ $attributes }}>{{ $label }}</x-badge>
