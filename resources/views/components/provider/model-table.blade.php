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
        <flux:table.column sortable :sorted="$sortField === 'input_price'" :direction="$sortDirection" wire:click="sortBy('input_price')">
            <flux:tooltip position="bottom" align="start">
                <span>Input</span>

                <flux:tooltip.content class="max-w-xs whitespace-normal">
                    $/M tokens for text models. Audio/image/video models show their native unit (/minute, /second, etc.).
                </flux:tooltip.content>
            </flux:tooltip>
        </flux:table.column>
        <flux:table.column sortable :sorted="$sortField === 'output_price'" :direction="$sortDirection" wire:click="sortBy('output_price')">Output</flux:table.column>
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

                <flux:table.cell class="tabular-nums">
                    {{ \App\Support\ModelFormatter::formatCost($model->input_price) }}
                    @if ($model->cache_read_price !== null || $model->cache_write_price !== null)
                    <flux:tooltip position="bottom" align="start" class="ml-1 inline-flex align-middle">
                        <button
                            type="button"
                            class="inline-flex text-zinc-400 transition-colors hover:text-zinc-600 dark:text-zinc-500 dark:hover:text-zinc-300"
                            aria-label="Show cached prices for {{ $model->name }}"
                        >
                            <flux:icon name="question-mark-circle" variant="micro" class="size-4" />
                        </button>

                        <flux:tooltip.content>
                            <span class="block">Cache read: {{ \App\Support\ModelFormatter::formatCost($model->cache_read_price) }}</span>
                            <span class="block">Cache write: {{ \App\Support\ModelFormatter::formatCost($model->cache_write_price) }}</span>
                        </flux:tooltip.content>
                    </flux:tooltip>
                @endif
                </flux:table.cell>

                <flux:table.cell class="tabular-nums">
                    {{ \App\Support\ModelFormatter::formatCost($model->output_price) }}
                    @if ($model->cache_read_price !== null || $model->cache_write_price !== null)
                    <flux:tooltip position="bottom" align="start" class="ml-1 inline-flex align-middle">
                        <button
                            type="button"
                            class="inline-flex text-zinc-400 transition-colors hover:text-zinc-600 dark:text-zinc-500 dark:hover:text-zinc-300"
                            aria-label="Show cached prices for {{ $model->name }}"
                        >
                            <flux:icon name="question-mark-circle" variant="micro" class="size-4" />
                        </button>

                        <flux:tooltip.content>
                            <span class="block">Cache read: {{ \App\Support\ModelFormatter::formatCost($model->cache_read_price) }}</span>
                            <span class="block">Cache write: {{ \App\Support\ModelFormatter::formatCost($model->cache_write_price) }}</span>
                        </flux:tooltip.content>
                    </flux:tooltip>
                @endif
                </flux:table.cell>

                <flux:table.cell class="tabular-nums">
                    {{ $model->context_window ? number_format((float) $model->context_window) : '-' }}
                </flux:table.cell>

                <flux:table.cell>
                    @php
                        $inputModalities = array_values(array_filter(array_map(
                            static fn (mixed $modality): string => trim((string) $modality),
                            (array) ($model->input_modalities ?? []),
                        )));
                        $outputModalities = array_values(array_filter(array_map(
                            static fn (mixed $modality): string => trim((string) $modality),
                            (array) ($model->output_modalities ?? []),
                        )));
                        $modalityStyles = [
                            'text' => ['bg-blue-100 text-blue-600 dark:bg-blue-500/15 dark:text-blue-400', null],
                            'image' => ['bg-emerald-100 text-emerald-600 dark:bg-emerald-500/15 dark:text-emerald-400', 'photo'],
                            'video' => ['bg-orange-100 text-orange-600 dark:bg-orange-500/15 dark:text-orange-400', 'video-camera'],
                            'audio' => ['bg-violet-100 text-violet-600 dark:bg-violet-500/15 dark:text-violet-400', 'speaker-wave'],
                            'file' => ['bg-amber-100 text-amber-600 dark:bg-amber-500/15 dark:text-amber-400', 'document'],
                            'pdf' => ['bg-amber-100 text-amber-600 dark:bg-amber-500/15 dark:text-amber-400', 'document-text'],
                            'document' => ['bg-amber-100 text-amber-600 dark:bg-amber-500/15 dark:text-amber-400', 'document'],
                        ];
                        $defaultModalityStyle = ['bg-zinc-100 text-zinc-600 dark:bg-zinc-500/15 dark:text-zinc-300', null];
                    @endphp

                    @if ($inputModalities === [] && $outputModalities === [])
                        <span class="text-sm text-zinc-500 dark:text-zinc-400">-</span>
                    @else
                        <span class="flex flex-wrap items-center gap-1">
                            @foreach ($inputModalities as $modality)
                                @php $style = $modalityStyles[strtolower($modality)] ?? $defaultModalityStyle; @endphp
                                <flux:tooltip position="bottom" align="start" :content="$modality">
                            <span
                                class="inline-flex size-7 shrink-0 items-center justify-center rounded-md {{ $style[0] }}"
                                role="img"
                                aria-label="{{ $modality }}"
                            >
                                @if ($style[1])
                                    <flux:icon :name="$style[1]" variant="micro" class="size-4" />
                                @else
                                    <span class="text-xs font-bold">{{ strtoupper(substr($modality, 0, 1)) }}</span>
                                @endif
                            </span>
                        </flux:tooltip>
                            @endforeach

                            @if ($inputModalities !== [] && $outputModalities !== [])
                                <flux:icon name="arrow-right" variant="micro" class="size-3.5 shrink-0 text-zinc-400" />
                            @endif

                            @foreach ($outputModalities as $modality)
                                @php $style = $modalityStyles[strtolower($modality)] ?? $defaultModalityStyle; @endphp
                                <flux:tooltip position="bottom" align="start" :content="$modality">
                            <span
                                class="inline-flex size-7 shrink-0 items-center justify-center rounded-md {{ $style[0] }}"
                                role="img"
                                aria-label="{{ $modality }}"
                            >
                                @if ($style[1])
                                    <flux:icon :name="$style[1]" variant="micro" class="size-4" />
                                @else
                                    <span class="text-xs font-bold">{{ strtoupper(substr($modality, 0, 1)) }}</span>
                                @endif
                            </span>
                        </flux:tooltip>
                            @endforeach
                        </span>
                    @endif
                </flux:table.cell>


            </flux:table.row>
        @endforeach
    </flux:table.rows>
</flux:table>
