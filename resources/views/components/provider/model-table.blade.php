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
        <flux:table.column sortable :sorted="$sortField === 'cache_read_price'" :direction="$sortDirection" wire:click="sortBy('cache_read_price')">Cache read</flux:table.column>
        <flux:table.column sortable :sorted="$sortField === 'cache_write_price'" :direction="$sortDirection" wire:click="sortBy('cache_write_price')">Cache write</flux:table.column>
        <flux:table.column sortable :sorted="$sortField === 'max_output_tokens'" :direction="$sortDirection" wire:click="sortBy('max_output_tokens')">Max output</flux:table.column>
        <flux:table.column>Modalities</flux:table.column>
        <flux:table.column>Capabilities</flux:table.column>
        <flux:table.column sortable :sorted="$sortField === 'release_date'" :direction="$sortDirection" wire:click="sortBy('release_date')">Released</flux:table.column>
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
                    @if ($model->family)
                        <div class="text-xs text-zinc-500 dark:text-zinc-400">{{ $model->family }}</div>
                    @endif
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

                <flux:table.cell class="tabular-nums">{{ \App\Support\ModelFormatter::formatCost($model->cache_read_price) }}</flux:table.cell>

                <flux:table.cell class="tabular-nums">{{ \App\Support\ModelFormatter::formatCost($model->cache_write_price) }}</flux:table.cell>

                <flux:table.cell class="tabular-nums">
                    {{ $model->max_output_tokens !== null ? number_format((float) $model->max_output_tokens) : '-' }}
                </flux:table.cell>

                <flux:table.cell>
                    <span class="text-sm text-zinc-600 dark:text-zinc-300">
                        {{ \App\Support\ModelFormatter::formatModalities($model->input_modalities, $model->output_modalities) }}
                    </span>
                </flux:table.cell>

                <flux:table.cell>
                    @php $capabilities = \App\Support\ModelFormatter::capabilities($model->supports_reasoning, $model->supports_tools, $model->supports_structured_output, $model->supports_temperature, $model->open_weights); @endphp
                    @forelse ($capabilities as $capability)
                        <flux:badge size="sm" color="zinc">{{ $capability }}</flux:badge>
                    @empty
                        <span class="text-sm text-zinc-500 dark:text-zinc-400">—</span>
                    @endforelse
                </flux:table.cell>

                <flux:table.cell class="tabular-nums">
                    {{ $model->release_date?->format('Y-m-d') ?? '-' }}
                </flux:table.cell>
            </flux:table.row>
        @endforeach
    </flux:table.rows>
</flux:table>
