<div class="grid grid-cols-1 items-start gap-6 xl:grid-cols-[minmax(0,1fr)_22rem]">
    <div class="space-y-6">
        <div class="space-y-1">
            <flux:heading size="xl">{{ $provider?->name ?? 'AI Models' }}</flux:heading>
            <flux:subheading>{{ trans_choice(':count model|:count models', $models->total(), ['count' => $models->total()]) }}</flux:subheading>
        </div>

        <div @class(['grid gap-3 sm:grid-cols-[minmax(0,1fr)_14rem]' => $provider === null])>
            <flux:input
                wire:model.live.debounce.300ms="search"
                type="search"
                placeholder="Search by model name or key..."
            />

            @if ($provider === null)
                <x-provider.filter :options="$providerOptions" :value="$providerFilter" />
            @endif
        </div>

        @if ($models->total() === 0)
            <div role="status" class="space-y-3 rounded-2xl border border-dashed border-slate-300 bg-white px-6 py-12 text-center dark:border-white/15 dark:bg-[#171c23]">
                <flux:heading size="md">{{ __('No models found') }}</flux:heading>
                <flux:subheading>
                    @if ($search !== '')
                        {{ __('No models match ":search". Try a different search term or clear the filters.', ['search' => $search]) }}
                    @else
                        {{ __('No models match the selected filters. Try clearing the filters.', []) }}
                    @endif
                </flux:subheading>
                @if ($search !== '' || $providerFilter !== '')
                    <flux:button wire:click="clearFilters" size="sm">{{ __('Clear search and filters') }}</flux:button>
                @endif
            </div>
        @else
            <x-provider.model-table
                :models="$models"
                :page-model-ids="$pageModelIds"
                :show-provider="$provider === null"
                :selection-provider="$selectedModels->first()?->provider"
                :sort-field="$sortField"
                :sort-direction="$sortDirection"
            />
        @endif
    </div>

    <x-provider.model-selection
        :selected-models="$selectedModels"
        :count="$selectedModels->count()"
        :selection-provider="$provider === null ? $selectedModels->first()?->provider : null"
        :show-provider="$provider === null"
    />

    <livewire:provider.config-builder wire:key="config-builder" />
</div>
