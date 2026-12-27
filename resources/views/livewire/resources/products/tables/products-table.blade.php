<div>
    <div class="surface p-3 sm:p-4 mb-4">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div class="flex-1"></div>
            <div class="flex flex-col gap-4 sm:flex-row sm:items-center">
                <flux:select wire:model.live="perPage" class="w-20">
                    <option value="3">3</option>
                    <option value="5">5</option>
                    <option value="10">10</option>
                </flux:select>
                <flux:button variant="primary" icon="plus" wire:click="$dispatch('open-create-product-modal')"
                    class="w-full sm:w-auto">
                    <span class="hidden sm:inline">{{ __('Nuevo producto') }}</span>
                    <span class="sm:hidden">{{ __('Nueva') }}</span>
                </flux:button>
            </div>
        </div>
    </div>

    <div class="surface overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200">
                <thead class="bg-gray-50">
                    <tr>
                        <th wire:click="sortBy('name')"
                            class="px-6 py-3 text-start text-xs font-medium text-gray-500 uppercase tracking-wider cursor-pointer hover:bg-gray-100">
                            <div class="flex items-start justify-start">
                                <span>Producto</span>
                                @if ($sortField === 'name')
                                    <flux:icon.chevron-up
                                        class="w-4 h-4 ml-1 {{ $sortDirection === 'desc' ? 'rotate-180' : '' }}" />
                                @endif
                            </div>
                        </th>
                        <th
                            class="px-6 py-3 text-center text-xs font-medium text-gray-500 uppercase tracking-wider cursor-pointer">
                            <div class="flex items-center justify-center">
                                <span>Descripción</span>
                            </div>
                        </th>
                        <th
                            class="px-6 py-3 text-center text-xs font-medium text-gray-500 uppercase tracking-wider">
                            Costo
                        </th>
                        <th
                            class="px-6 py-3 text-center text-xs font-medium text-gray-500 uppercase tracking-wider cursor-pointer">
                            <div class="flex items-center justify-center">
                                <span>Acciones</span>
                            </div>
                        </th>
                    </tr>
                </thead>
                <tbody class="bg-white divide-y divide-gray-200">
                    @forelse($products as $product)
                        <tr class="hover:bg-gray-50">
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 text-start">
                                {{ $product->name }}
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 text-center">
                                {{ $product->description }}
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-center {{ $product->cost === null ? 'text-gray-400' : 'text-gray-900' }}">
                                {{ $product->cost === null ? 'Sin costo' : \App\Support\Money::format((float) $product->cost) }}
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 text-center">
                                <flux:button variant="ghost" size="sm" icon="pencil"
                                    wire:click="$dispatch('open-update-product-modal', {id: {{ $product->id }}})"
                                    aria-label="{{ __('Editar producto') }}" />
                                <flux:button variant="ghost" size="sm" icon="trash"
                                    wire:click="$dispatch('open-delete-product-modal', {id: {{ $product->id }}})"
                                    aria-label="{{ __('Eliminar producto') }}" />
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="px-6 py-4 text-center text-sm text-gray-500">
                                No hay productos registrados.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <livewire:resources.products.create-product-modal />
    <livewire:resources.products.update-product-modal />
    <livewire:resources.products.delete-product-modal />
</div>
