@props(['title' => null, 'description' => null, 'icon' => null, 'actions' => null])

<div {{ $attributes->class('surface p-4 sm:p-6') }}>
    @if ($title)
        <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
            <div class="flex min-w-0 items-center gap-3">
                @if ($icon)
                    <span class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-primary-100 text-primary-800">
                        <flux:icon :icon="$icon" class="size-5" />
                    </span>
                @endif
                <div class="min-w-0">
                    <h3 class="font-semibold text-gray-900">{{ $title }}</h3>
                    @if ($description)
                        <p class="text-sm text-gray-500">{{ $description }}</p>
                    @endif
                </div>
            </div>
            {{ $actions }}
        </div>
    @endif

    {{ $slot }}
</div>
