<?php

namespace App\Livewire;

use App\Models\AgentConfig;
use App\Models\AiModel;
use App\Models\AiProvider;
use App\Queries\ModelCatalogQuery;
use App\Services\ModelSelectionService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * @property-read AiProvider|null $provider
 * @property-read LengthAwarePaginator<int, AiModel> $models
 * @property-read Collection<int, AiModel> $selectedModels
 */
class ModelsPage extends Component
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
        $selectedModels = $this->selectedModels;
        $provider = $this->selection()->soleProvider($selectedModels);

        if ($provider === null) {
            return;
        }

        $config = AgentConfig::create([
            'provider_name' => $provider->name,
            'provider_api' => $provider->api,
            'model_ids' => $selectedModels->modelKeys(),
        ]);

        $this->dispatch('load-codex-config', provider: $provider->id, config: $config->id);
    }

    public function updatingSelected(): void
    {
        $this->previousProviderId ??= $this->selection()->firstProviderId($this->selected, $this->provider);
    }

    public function updatedSelected(): void
    {
        unset($this->selectedModels);

        $this->selected = $this->selection()->restrictToSingleProvider(
            $this->selected,
            $this->previousProviderId,
            $this->provider,
        );

        unset($this->selectedModels);
    }

    public function reorder(int $from, int $to): void
    {
        $this->selected = $this->selection()->reorder($this->selected, $from, $to);

        unset($this->selectedModels);
    }

    public function removeSelected(int|string $id): void
    {
        $this->selected = $this->selection()->remove($this->selected, $id);

        unset($this->selectedModels);
    }

    public function sortBy(string $field): void
    {
        if (! $this->catalogQuery()->isSortableField($field)) {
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

    public function togglePageSelection(): void
    {
        $this->selected = $this->selection()->togglePage($this->selected, $this->pageModelIds());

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

    public function clearFilters(): void
    {
        $this->reset('search', 'providerFilter');
        $this->resetPage();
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
        return $this->catalogQuery()->paginate();
    }

    /** @return Collection<int, AiModel> */
    #[Computed]
    public function selectedModels(): Collection
    {
        return $this->selection()->resolve($this->selected, $this->provider);
    }

    /** @return list<int> */
    protected function pageModelIds(): array
    {
        return $this->selection()->pageIds(
            $this->models->getCollection(),
            $this->selectedModels->first()?->provider_id,
        );
    }

    /** @return array{provider: AiProvider|null, providerOptions: \Illuminate\Support\Collection<string, string>|array<never, never>, models: LengthAwarePaginator<int, AiModel>, selectedModels: Collection<int, AiModel>, pageModelIds: list<int>} */
    public function with(): array
    {
        return [
            'provider' => $this->provider,
            'providerOptions' => $this->slug === null
                ? ModelCatalogQuery::providerOptions()
                : [],
            'models' => $this->models,
            'selectedModels' => $this->selectedModels,
            'pageModelIds' => $this->pageModelIds(),
        ];
    }

    private function selection(): ModelSelectionService
    {
        return app(ModelSelectionService::class);
    }

    private function catalogQuery(): ModelCatalogQuery
    {
        return new ModelCatalogQuery(
            search: $this->search,
            provider: $this->provider,
            providerFilter: $this->providerFilter,
            sortField: $this->sortField,
            sortDirection: $this->sortDirection,
            allowProviderSort: $this->slug === null,
        );
    }
}
