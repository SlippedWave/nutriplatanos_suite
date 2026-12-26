@props(['title', 'detail' => null, 'value', 'href' => null])

@php($tag = $href ? 'a' : 'div')
<li>
    <{{ $tag }} @if ($href) href="{{ $href }}" wire:navigate @endif
        @class(['-mx-2 flex items-center justify-between gap-3 rounded-lg px-2 py-2.5', 'hover:bg-gray-50' => $href])>
        <span class="min-w-0">
            <span class="block truncate text-sm font-medium text-gray-900">{{ $title }}</span>
            @if ($detail) <span class="block text-xs text-gray-500">{{ $detail }}</span> @endif
        </span>
        <span class="flex shrink-0 items-center gap-2">
            {{ $slot }}
            <span class="text-sm font-semibold tabular-nums text-gray-900">{{ $value }}</span>
        </span>
    </{{ $tag }}>
</li>
