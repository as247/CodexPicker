@props([
    'models',
    'pageModelIds',
    'sortField',
    'sortDirection',
    'showProvider' => false,
    'selectionProvider' => null,
])

<flux:table :paginate="$models">
    <flux:table.columns>
        <flux:table.column>
            <flux:checkbox
                wire:key="select-page-{{ implode('-', $pageModelIds) }}"
                wire:click="togglePageSelection"
                wire:loading.attr="disabled"
                wire:target="togglePageSelection"
                :disabled="$pageModelIds === []"
                aria-label="{{ $selectionProvider ? 'Select all models from '.$selectionProvider->name.' on this page' : 'Select all models on this page' }}"
                x-data="{ pageModelIds: @js($pageModelIds) }"
                x-effect="$el.checked = pageModelIds.length > 0 && pageModelIds.every(id => $wire.selected.some(selectedId => Number(selectedId) === id))"
            />
        </flux:table.column>
        <flux:table.column sortable :sorted="$sortField === 'name'" :direction="$sortDirection" wire:click="sortBy('name')">Model</flux:table.column>
        @if ($showProvider)
            <flux:table.column sortable :sorted="$sortField === 'provider'" :direction="$sortDirection" wire:click="sortBy('provider')">Provider</flux:table.column>
        @endif
        <flux:table.column sortable :sorted="$sortField === 'input_price'" :direction="$sortDirection" wire:click="sortBy('input_price')">Input price</flux:table.column>
        <flux:table.column sortable :sorted="$sortField === 'output_price'" :direction="$sortDirection" wire:click="sortBy('output_price')">Output price</flux:table.column>
        <flux:table.column sortable :sorted="$sortField === 'context_window'" :direction="$sortDirection" wire:click="sortBy('context_window')">Context</flux:table.column>
        <flux:table.column>Modalities</flux:table.column>
    </flux:table.columns>

    <flux:table.rows>
        @foreach ($models as $model)
            <flux:table.row :key="$model->id">
                <flux:table.cell>
                    <flux:checkbox
                        wire:model.live="selected"
                        value="{{ $model->id }}"
                        :disabled="$showProvider && $selectionProvider !== null && $model->provider_id !== $selectionProvider->id"
                        aria-label="Select {{ $model->name }}"
                    />
                </flux:table.cell>

                <flux:table.cell>
                    @if ($model->view_link)
                        <flux:link href="{{ $model->view_link }}" target="_blank" rel="noopener">
                            {{ $model->name }}
                        </flux:link>
                    @else
                        <div class="font-medium">{{ $model->name }}</div>
                    @endif
                    <div class="text-xs text-zinc-500 dark:text-zinc-400">{{ $model->model_id }}</div>
                </flux:table.cell>

                @if ($showProvider)
                    <flux:table.cell>
                        <flux:link :href="route('provider', ['slug' => $model->provider->slug])" wire:navigate>
                            {{ $model->provider->name }}
                        </flux:link>
                    </flux:table.cell>
                @endif

                <flux:table.cell class="tabular-nums">{{ \App\Support\ModelFormatter::formatCost($model->input_price) }}</flux:table.cell>

                <flux:table.cell class="tabular-nums">{{ \App\Support\ModelFormatter::formatCost($model->output_price) }}</flux:table.cell>

                <flux:table.cell class="tabular-nums">
                    {{ $model->context_window !== null ? number_format((float) $model->context_window) : '-' }}
                </flux:table.cell>

                <flux:table.cell>
                    <span class="text-sm text-zinc-600 dark:text-zinc-300">
                        {{ \App\Support\ModelFormatter::formatModalities($model->input_modalities, $model->output_modalities) }}
                    </span>
                </flux:table.cell>
            </flux:table.row>
        @endforeach
    </flux:table.rows>
</flux:table>
