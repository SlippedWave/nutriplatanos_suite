@props(['label'])

<div {{ $attributes }}>
    <dt class="text-xs font-medium text-gray-500">{{ $label }}</dt>
    <dd class="mt-1 text-sm font-medium text-gray-900">{{ $slot }}</dd>
</div>
