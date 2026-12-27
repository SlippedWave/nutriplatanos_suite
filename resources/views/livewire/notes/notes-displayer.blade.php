<x-card class="my-6">
    <div class="flex items-center justify-between mb-4">
        <h3 class="text-lg font-medium text-gray-900">Notas</h3>
        @if(!method_exists($notable, 'trashed') || !$notable->trashed())
            <flux:button
            variant="primary"
            class="btn-secondary"
            icon="plus"
            wire:click="openCreateNoteModal">
            Añadir nota
            </flux:button>
        @endif
    </div>
    <ul class="list-disc pl-5 space-y-2">
        @forelse ($query as $note)
            <li class="text-sm text-gray-700">
                <span class="font-semibold">{{ $note->created_at->toLocal()->format('d/m/Y H:i') }}:</span> {{ $note->content }}
            </li>
        @empty
            <li class="text-sm text-gray-500">No hay notas registradas.</li>
        @endforelse
    </ul>

    @include('components.notes.create-note-modal')

</x-card>
