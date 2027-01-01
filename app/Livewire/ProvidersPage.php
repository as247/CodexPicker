<?php

namespace App\Livewire;

use App\Models\AiProvider;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class ProvidersPage extends Component
{
    use WithPagination;

    #[Url]
    public string $search = '';

    #[Url]
    public string $sortField = 'name';

    #[Url]
    public string $sortDirection = 'asc';

    public function sortBy(string $field): void
    {
        if (! in_array($field, ['name', 'models_count'])) {
            return;
        }

        if ($this->sortField === $field) {
            $this->sortDirection = $this->sortDirection === 'asc' ? 'desc' : 'asc';
        } else {
            $this->sortField = $field;
            $this->sortDirection = 'asc';
        }
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset('search');
        $this->resetPage();
    }

    /** @return array{providers: LengthAwarePaginator<int, AiProvider>} */
    public function with(): array
    {
        $sortField = in_array($this->sortField, ['name', 'models_count'], true) ? $this->sortField : 'name';
        $sortDirection = $this->sortDirection === 'desc' ? 'desc' : 'asc';

        return [
            'providers' => AiProvider::query()
                ->has('models')
                ->withCount('models')
                ->when($this->search !== '', fn (Builder $query) => $query->where('name', 'like', '%'.$this->search.'%'))
                ->orderBy($sortField, $sortDirection)
                ->paginate(15),
        ];
    }
}
