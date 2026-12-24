@props(['tone' => 'neutral'])

@php
    $tones = [
        'neutral' => 'bg-gray-100 text-gray-700 ring-gray-500/20',
        'primary' => 'bg-primary-100 text-primary-800 ring-primary-600/30',
        'success' => 'bg-success-50 text-success-700 ring-success-600/25',
        'warning' => 'bg-warning-50 text-warning-800 ring-warning-600/25',
        'danger' => 'bg-danger-50 text-danger-700 ring-danger-600/20',
        'info' => 'bg-info-50 text-info-700 ring-info-600/20',
        'refund' => 'bg-orange-50 text-orange-800 ring-orange-600/25',
    ];
@endphp

<span {{ $attributes->class(['inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-xs font-medium whitespace-nowrap ring-1 ring-inset', $tones[$tone] ?? $tones['neutral']]) }}>{{ $slot }}</span>
