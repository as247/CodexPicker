<div class="grid grid-cols-1 items-start gap-6 xl:grid-cols-[minmax(0,1fr)_22rem]">
    <div class="space-y-6">
        <div class="space-y-1">
            <flux:heading size="xl">{{ $provider?->name ?? 'AI Models' }}</flux:heading>
            <flux:subheading>{{ $models->total() }} models</flux:subheading>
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

        <x-provider.model-table
            :models="$models"
            :page-model-ids="$pageModelIds"
            :show-provider="$provider === null"
            :selection-provider="$selectedModels->first()?->provider"
            :sort-field="$sortField"
            :sort-direction="$sortDirection"
            :format-cost="$this->formatCost(...)"
            :format-modalities="$this->formatModalities(...)"
        />
    </div>

    <x-provider.model-selection
        :selected-models="$selectedModels"
        :count="$selectedModels->count()"
        :selection-provider="$provider === null ? $selectedModels->first()?->provider : null"
        :show-provider="$provider === null"
    />

    <livewire:provider.config-builder wire:key="config-builder" />
</div>
