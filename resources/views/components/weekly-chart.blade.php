@props(['weeks'])

{{-- Vendido y cobrado por semana. Colores validados para daltonismo; los datos exactos están en el tooltip y en la tabla. --}}
@php
    use App\Support\Money;
    use Illuminate\Support\Carbon;

    $series = ['sold' => ['Vendido', 'bg-green-700'], 'collected' => ['Cobrado', 'bg-blue-500']];
    $peak = max(1, collect($weeks)->flatten()->max());
    $magnitude = 10 ** floor(log10($peak));
    $top = collect([1, 2, 4, 5, 10])->map(fn ($step) => $step * $magnitude)->first(fn ($value) => $value >= $peak);
    $tick = fn ($value) => '$' . ($top >= 10000 ? rtrim(rtrim(number_format($value / 1000, 1), '0'), '.') . 'K' : number_format($value, $top < 4 ? 2 : 0));
    $label = fn ($week) => Carbon::parse($week)->format('d/m');
@endphp

<div {{ $attributes }}>
    <div class="mb-4 flex gap-4 text-sm text-gray-600" aria-hidden="true">
        @foreach ($series as [$name, $color])
            <span class="flex items-center gap-1.5"><span class="size-3 rounded-sm {{ $color }}"></span>{{ $name }}</span>
        @endforeach
    </div>

    <div class="flex gap-2">
        <div class="flex h-48 flex-col justify-between text-right text-xs tabular-nums text-gray-500" aria-hidden="true">
            @foreach ([1, 0.5, 0] as $share)
                <span class="-my-2">{{ $tick($top * $share) }}</span>
            @endforeach
        </div>
        <div class="relative min-w-0 flex-1">
            <div class="absolute inset-x-0 top-0 flex h-48 flex-col justify-between" aria-hidden="true">
                <span class="h-px bg-gray-200"></span><span class="h-px bg-gray-200"></span><span class="h-px bg-gray-300"></span>
            </div>
            <div class="relative flex">
                @foreach ($weeks as $week => $values)
                    <div class="group relative min-w-0 flex-1 rounded focus-visible:outline-2 focus-visible:outline-primary-600" tabindex="0" role="img"
                        aria-label="Semana del {{ $label($week) }}: vendido {{ Money::format($values['sold']) }}, cobrado {{ Money::format($values['collected']) }}">
                        <div class="flex h-48 items-end justify-center gap-0.5 px-1 group-hover:bg-gray-500/5">
                            @foreach ($series as $key => [$name, $color])
                                <span class="w-full max-w-5 rounded-t {{ $color }}" style="height: {{ round(max(0, $values[$key]) / $top * 100, 2) }}%"></span>
                            @endforeach
                        </div>
                        <p @class(['mt-2 text-center text-xs tabular-nums text-gray-500', 'max-sm:invisible' => $loop->remaining % 2])>{{ $label($week) }}</p>
                        <div @class([
                            'pointer-events-none absolute top-2 z-10 hidden w-44 rounded-lg bg-gray-900 p-3 text-xs text-white shadow-lg group-hover:block group-focus:block',
                            'left-0' => $loop->index < $loop->count / 2,
                            'right-0' => $loop->index >= $loop->count / 2,
                        ])>
                            <p class="mb-1 font-medium">Semana del {{ $label($week) }}</p>
                            @foreach ($series as $key => [$name, $color])
                                <p class="flex items-center gap-1.5">
                                    <span class="size-2 rounded-sm {{ $color }}"></span>{{ $name }}
                                    <span class="ml-auto tabular-nums">{{ Money::format($values[$key]) }}</span>
                                </p>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>

    <details class="mt-4 text-sm">
        <summary class="cursor-pointer text-gray-600 hover:text-gray-900">Ver como tabla</summary>
        <table class="mt-2 w-full tabular-nums">
            <thead class="text-xs text-gray-500">
                <tr><th class="py-1 text-left font-medium">Semana del</th><th class="py-1 text-right font-medium">Vendido</th><th class="py-1 text-right font-medium">Cobrado</th></tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @foreach ($weeks as $week => $values)
                    <tr><td class="py-1">{{ $label($week) }}</td><td class="py-1 text-right">{{ Money::format($values['sold']) }}</td><td class="py-1 text-right">{{ Money::format($values['collected']) }}</td></tr>
                @endforeach
            </tbody>
        </table>
    </details>
</div>
