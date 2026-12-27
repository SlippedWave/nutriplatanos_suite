<x-layouts.app :title="__('Panel de Control - Nutriplatanos')">
    @php($user = auth()->user())
    <div class="mx-auto flex w-full max-w-7xl flex-1 flex-col gap-6">
        <x-welcome-section :welcome-message="match ($user->role) {
            'admin' => 'Cómo va el negocio y qué necesita atención hoy.',
            'coordinator' => 'Lo que necesita atención hoy.',
            default => 'Tu ruta de hoy.',
        }" />

        @if ($user->isCarrier())
            @include('dashboard.carrier')
        @else
            @includeWhen($user->isAdmin(), 'dashboard.business')
            @include('dashboard.operations')
        @endif
    </div>
</x-layouts.app>
