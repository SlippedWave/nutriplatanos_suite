@props(['percent'])

<div class="flex items-center gap-3">
    <div class="h-2 min-w-16 flex-1 overflow-hidden rounded-full bg-green-100" role="progressbar" aria-label="Avance de la meta" aria-valuenow="{{ min(100, $percent) }}" aria-valuemin="0" aria-valuemax="100">
        <div class="h-full rounded-full bg-green-700" style="width: {{ min(100, max(0, $percent)) }}%"></div>
    </div>
    <span class="text-sm font-medium tabular-nums">{{ $percent }}%</span>
</div>
