@props(['label', 'value', 'icon' => null, 'tone' => 'neutral', 'href' => null, 'hint' => null])

{{-- Tarjeta de una sola cifra. `tone` pinta el icono; el número queda neutro salvo en danger y success. --}}
@php
    $tones = [
        'neutral' => 'bg-gray-100 text-gray-600',
        'primary' => 'bg-primary-100 text-primary-800',
        'success' => 'bg-success-100 text-success-700',
        'warning' => 'bg-warning-100 text-warning-800',
        'danger' => 'bg-danger-100 text-danger-700',
        'info' => 'bg-info-100 text-info-700',
        'refund' => 'bg-orange-100 text-orange-700',
    ];
    $valueColor = ['danger' => 'text-danger-700', 'success' => 'text-success-700'][$tone] ?? 'text-gray-900';
    $tag = $href ? 'a' : 'div';
@endphp

<{{ $tag }} @if ($href) href="{{ $href }}" wire:navigate @endif
    {{ $attributes->class(['surface flex items-center gap-4 p-4 sm:p-5', 'transition hover:-translate-y-0.5 hover:shadow-card-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-600' => $href]) }}>
    @if ($icon)
        <span class="flex size-11 shrink-0 items-center justify-center rounded-xl {{ $tones[$tone] ?? $tones['neutral'] }}">
            <flux:icon :icon="$icon" class="size-6" />
        </span>
    @endif
    <div class="min-w-0 flex-1">
        <p class="text-sm text-gray-500">{{ $label }}</p>
        <p class="mt-0.5 text-2xl font-semibold tracking-tight tabular-nums {{ $valueColor }}">{{ $value }}</p>
        @if ($hint)
            <p class="mt-0.5 text-xs text-gray-500">{{ $hint }}</p>
        @endif
    </div>
    {{ $slot }}
</{{ $tag }}>
