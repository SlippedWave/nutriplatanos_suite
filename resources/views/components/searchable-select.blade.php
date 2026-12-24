@props([
    'model', // Livewire property that holds the selected id
    'options' => [], // [['id' => int, 'name' => string], ...]
    'label',
    'placeholder' => 'Escribe para buscar...',
])

{{-- Filters in the browser so it stays instant on a poor mobile connection. --}}
<div x-data="{
        value: $wire.entangle('{{ $model }}'),
        options: @js(collect($options)->values()).sort((a, b) => a.name.localeCompare(b.name, 'es')),
        query: '',
        open: false,
        active: 0,
        normalize(text) { return String(text).normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase(); },
        get selected() { return this.options.find(o => String(o.id) === String(this.value ?? '')); },
        get matches() {
            const words = this.normalize(this.query).split(/\s+/).filter(Boolean);
            return this.options.filter(o => words.every(w => this.normalize(o.name).includes(w)));
        },
        show() { this.query = ''; this.active = 0; this.open = true; },
        close() { this.open = false; },
        choose(option) { if (option) { this.value = option.id; this.close(); } },
        move(step) {
            if (!this.open) { this.show(); return; }
            this.active = Math.max(0, Math.min(this.matches.length - 1, this.active + step));
            this.$nextTick(() => this.$refs.list?.querySelector('[aria-selected=true]')?.scrollIntoView({ block: 'nearest' }));
        },
    }"
    x-id="['searchable-select']"
    x-on:click.outside="close()"
    {{ $attributes->class('relative') }}>
    <label x-bind:for="$id('searchable-select')" class="block text-sm font-medium text-gray-800 mb-2">{{ $label }}</label>

    <input type="text" role="combobox" autocomplete="off" aria-autocomplete="list"
        x-bind:id="$id('searchable-select')"
        x-bind:aria-expanded="open"
        x-bind:aria-controls="$id('searchable-select') + '-list'"
        x-bind:value="open ? query : (selected?.name ?? '')"
        x-bind:placeholder="selected?.name ?? @js($placeholder)"
        x-on:focus="show()"
        x-on:click="if (!open) show()"
        x-on:input="query = $event.target.value; active = 0; open = true"
        x-on:keydown.down.prevent="move(1)"
        x-on:keydown.up.prevent="move(-1)"
        x-on:keydown.enter.prevent="if (open) choose(matches[active])"
        x-on:keydown.escape="if (open) { $event.preventDefault(); $event.stopPropagation(); close(); }"
        x-on:keydown.tab="close()"
        class="w-full h-10 rounded-lg border border-gray-300 bg-white px-3 text-sm text-gray-900" />

    <ul x-ref="list" x-show="open" style="display: none" role="listbox" x-bind:id="$id('searchable-select') + '-list'"
        class="absolute z-50 mt-1 w-full max-h-60 overflow-y-auto rounded-lg border border-gray-200 bg-white shadow-sm">
        <template x-for="(option, index) in matches" :key="option.id">
            <li role="option" x-text="option.name"
                x-bind:aria-selected="index === active"
                x-bind:class="index === active ? 'bg-gray-100' : ''"
                x-on:mousemove="active = index"
                x-on:mousedown.prevent="choose(option)"
                class="px-3 py-2 text-sm text-gray-900 cursor-pointer"></li>
        </template>
        <li x-show="matches.length === 0" class="px-3 py-2 text-sm text-gray-500">Sin resultados</li>
    </ul>

    <flux:error name="{{ $model }}" />
</div>
