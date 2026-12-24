
<div
    x-data="{
        show: $wire.entangle('show'),
        duration: $wire.entangle('duration'),
        timer: null,
        scheduleHide() {
            if (this.timer) {
                clearTimeout(this.timer);
            }
            this.timer = setTimeout(() => this.show = false, this.duration);
        }
    }"
    x-effect="if (show) scheduleHide()"
    x-show="show"
    x-transition:enter="transition ease-out duration-300"
    x-transition:enter-start="opacity-0 -translate-y-1"
    x-transition:enter-end="opacity-100 translate-y-0"
    x-transition:leave="transition ease-in duration-200"
    x-transition:leave-start="opacity-100"
    x-transition:leave-end="opacity-0"
    @class([
        'px-4 py-3 rounded-lg border flex justify-between items-center gap-3',
        'bg-success-50 border-success-200 text-success-700' => $type === 'success',
        'bg-warning-50 border-warning-200 text-warning-700' => in_array($type, ['validation-exception', 'exception']),
        'bg-info-50 border-info-200 text-info-700' => $type === 'info',
        'bg-danger-50 border-danger-200 text-danger-700' => !in_array($type, ['success', 'validation-exception', 'exception', 'info']),
    ])
>
    <div>{{ $text }}</div>

    <button type="button" @click="show = false" class="opacity-70 hover:opacity-100">
        <span class="sr-only">Cerrar</span>
        <flux:icon.x-mark class="w-4 h-4" />
    </button>
</div>