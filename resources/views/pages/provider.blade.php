<?php

use App\Models\AgentConfig;
use App\Models\AiModel;
use App\Models\AiProvider;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\WithPagination;

new class extends Livewire\Component
{
    use WithPagination;

    #[Locked]
    public ?string $slug = null;

    private ?int $previousProviderId = null;

    #[Url]
    public string $search = '';

    #[Url(as: 'provider')]
    public string $providerFilter = '';

    #[Url]
    public string $sortField = 'name';

    #[Url]
    public string $sortDirection = 'asc';

    /** @var list<int|string> */
    public array $selected = [];

    public function createAgentConfig(): void
    {
        $provider = $this->selectedModels->first()?->provider;

        if ($provider === null || $this->selectedModels->contains(fn (AiModel $model): bool => $model->provider_id !== $provider->id)) {
            return;
        }

        $config = AgentConfig::create([
            'provider_name' => $provider->name,
            'provider_api' => $provider->api,
            'model_ids' => $this->selectedModels->modelKeys(),
        ]);

        $this->dispatch('load-codex-config', provider: $provider->id, config: $config->id);
    }

    public function updatingSelected(): void
    {
        $this->previousProviderId ??= $this->selectedModels->first()?->provider_id;
    }

    public function updatedSelected(): void
    {
        unset($this->selectedModels);
        $providerId = $this->previousProviderId ?? $this->selectedModels->first()?->provider_id;
        $allowedIds = array_flip($this->selectedModels->where('provider_id', $providerId)->modelKeys());

        $this->selected = array_values(array_unique(array_filter(
            $this->selected,
            fn (mixed $id): bool => (is_int($id) || is_string($id)) && isset($allowedIds[$id]),
        )));

        unset($this->selectedModels);
    }

    public function reorder(int $from, int $to): void
    {
        $selected = array_values($this->selected);

        if (! isset($selected[$from]) || $to < 0 || $to >= count($selected) || $from === $to) {
            return;
        }

        [$moved] = array_splice($selected, $from, 1);
        array_splice($selected, $to, 0, [$moved]);

        $this->selected = $selected;

        unset($this->selectedModels);
    }

    public function removeSelected(int|string $id): void
    {
        $this->selected = array_values(array_filter(
            $this->selected,
            fn (int|string $selectedId): bool => (int) $selectedId !== (int) $id,
        ));

        unset($this->selectedModels);
    }

    public function sortBy(string $field): void
    {
        if (! in_array($field, $this->sortableFields(), true)) {
            return;
        }

        if ($this->sortField === $field) {
            $this->sortDirection = $this->sortDirection === 'asc' ? 'desc' : 'asc';
        } else {
            $this->sortField = $field;
            $this->sortDirection = 'asc';
        }

        $this->resetPage();
    }

    /** @return list<string> */
    private function sortableFields(): array
    {
        $fields = ['name', 'input_price', 'output_price', 'context_window'];

        if ($this->slug === null) {
            $fields[] = 'provider';
        }

        return $fields;
    }

    public function togglePageSelection(): void
    {
        $pageModelIds = $this->pageModelIds();
        $missing = array_diff($pageModelIds, $this->selected);
        $this->selected = $missing === []
            ? array_values(array_diff($this->selected, $pageModelIds))
            : array_merge($this->selected, $missing);

        unset($this->selectedModels);
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingProviderFilter(): void
    {
        $this->resetPage();
    }

    public function formatCost(string|float|null $cost): string
    {
        if ($cost === null || $cost < 0) {
            return '—';
        }

        $formatted = rtrim(rtrim(number_format((float) $cost, 8, '.', ''), '0'), '.');

        return '$'.($formatted === '' || $formatted === '-0' ? '0' : $formatted);
    }

    public function formatModalities(mixed $input, mixed $output): string
    {
        if (! is_array($input) && ! is_array($output)) {
            return '—';
        }

        $input = is_array($input) ? $input : [];
        $output = is_array($output) ? $output : [];

        return implode(', ', $input).' -> '.implode(', ', $output);
    }

    #[Computed]
    public function provider(): ?AiProvider
    {
        return $this->slug === null ? null : AiProvider::query()
            ->where('slug', $this->slug)
            ->firstOrFail();
    }

    /** @return LengthAwarePaginator<int, AiModel> */
    #[Computed]
    public function models(): LengthAwarePaginator
    {
        $query = AiModel::query()->with('provider');

        if ($this->provider !== null) {
            $query->whereBelongsTo($this->provider, 'provider');
        } elseif ($this->providerFilter !== '') {
            $query->whereHas('provider', fn (Builder $query) => $query->where('slug', $this->providerFilter));
        }

        $sortField = in_array($this->sortField, $this->sortableFields(), true) ? $this->sortField : 'name';
        $direction = $this->sortDirection === 'desc' ? 'desc' : 'asc';

        if ($sortField === 'provider') {
            $query->orderBy(AiProvider::query()->select('name')->whereColumn('ai_providers.id', 'ai_models.provider_id'), $direction);
            $sortField = 'name';
            $direction = 'asc';
        }

        $terms = preg_split('/[\s-]+/u', $this->search, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        foreach ($terms as $term) {
            $pattern = '%'.strtr($term, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';

            $query->where(fn (Builder $query) => $query
                ->whereRaw("LOWER(name) LIKE LOWER(?) ESCAPE '!'", [$pattern])
                ->orWhereRaw("LOWER(model_id) LIKE LOWER(?) ESCAPE '!'", [$pattern]));
        }

        if ($terms !== []) {
            $normalizedSearch = implode(' ', $terms);
            $searchWithOriginalSpacing = trim(str_replace('-', ' ', $this->search));

            $query->orderByRaw(
                "CASE WHEN LOWER(TRIM(REPLACE(name, '-', ' '))) IN (LOWER(?), LOWER(?))
                    OR LOWER(TRIM(REPLACE(model_id, '-', ' '))) IN (LOWER(?), LOWER(?)) THEN 0 ELSE 1 END",
                [$normalizedSearch, $searchWithOriginalSpacing, $normalizedSearch, $searchWithOriginalSpacing],
            );
        }

        return $query
            ->orderBy($sortField, $direction)
            ->orderBy('id')
            ->paginate(15);
    }

    /** @return list<int> */
    protected function pageModelIds(): array
    {
        $models = $this->models->getCollection();
        $providerId = $this->selectedModels->first()?->provider_id;

        if ($providerId !== null) {
            $models = $models->where('provider_id', $providerId);
        } elseif ($models->pluck('provider_id')->unique()->count() > 1) {
            return [];
        }

        return $models->modelKeys();
    }

    /** @return Collection<int, AiModel> */
    #[Computed]
    public function selectedModels(): Collection
    {
        $ids = array_values(array_filter(
            $this->selected,
            fn (mixed $id): bool => is_int($id) || (is_string($id) && ctype_digit($id)),
        ));

        if ($ids === []) {
            return new Collection;
        }

        $query = AiModel::query()->with('provider')->whereIntegerInRaw('id', $ids);

        if ($this->provider !== null) {
            $query->whereBelongsTo($this->provider, 'provider');
        }

        $order = array_flip(array_map(intval(...), $ids));

        return $query->get()
            ->sortBy(fn (AiModel $model): int => $order[$model->id])
            ->values();
    }

    public function with(): array
    {
        return [
            'provider' => $this->provider,
            'providerOptions' => $this->slug === null
                ? AiProvider::query()->has('models')->orderBy('name')->orderBy('slug')->pluck('name', 'slug')
                : [],
            'models' => $this->models,
            'selectedModels' => $this->selectedModels,
            'pageModelIds' => $this->pageModelIds(),
        ];
    }
}; ?>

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
                <flux:select wire:model.live="providerFilter" aria-label="Filter by provider">
                    <flux:select.option value="">All providers</flux:select.option>
                    @foreach ($providerOptions as $slug => $name)
                        <flux:select.option :value="$slug">{{ $name }}</flux:select.option>
                    @endforeach
                </flux:select>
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
