<?php

namespace App\Queries;

use App\Models\AiModel;
use App\Models\AiProvider;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class ModelCatalogQuery
{
    /** @var list<string> */
    private const SORTABLE_FIELDS = ['name', 'input_price', 'output_price', 'cache_read_price', 'cache_write_price', 'context_window', 'max_output_tokens', 'release_date'];

    /** @var list<string> */
    private const PRICE_SORT_FIELDS = ['input_price', 'output_price', 'cache_read_price', 'cache_write_price'];

    /** @var list<string> */
    private const LIMIT_SORT_FIELDS = ['context_window', 'max_output_tokens'];

    public function __construct(
        private string $search = '',
        private ?AiProvider $provider = null,
        private string $providerFilter = '',
        private string $sortField = 'name',
        private string $sortDirection = 'asc',
        private bool $allowProviderSort = false,
    ) {}

    /** @return list<string> */
    public function sortableFields(): array
    {
        $fields = self::SORTABLE_FIELDS;

        if ($this->allowProviderSort) {
            $fields[] = 'provider';
        }

        return $fields;
    }

    public function isSortableField(string $field): bool
    {
        return in_array($field, $this->sortableFields(), true);
    }

    /**
     * @return Collection<string, string>
     */
    public static function providerOptions(): Collection
    {
        return AiProvider::query()
            ->has('models')
            ->orderBy('name')
            ->orderBy('slug')
            ->pluck('name', 'slug');
    }

    /** @return LengthAwarePaginator<int, AiModel> */
    public function paginate(int $perPage = 15): LengthAwarePaginator
    {
        $query = AiModel::query()->with('provider');

        $this->applyProviderScope($query);

        $sortField = $this->isSortableField($this->sortField) ? $this->sortField : 'name';
        $direction = $this->sortDirection === 'desc' ? 'desc' : 'asc';

        if ($sortField === 'provider') {
            $query->orderBy(AiProvider::query()->select('name')->whereColumn('ai_providers.id', 'ai_models.provider_id'), $direction);
            $sortField = 'name';
            $direction = 'asc';
        }

        $terms = $this->searchTerms();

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

        if (in_array($sortField, self::PRICE_SORT_FIELDS, true)) {
            $query->orderByRaw("CASE WHEN {$sortField} IS NULL OR CAST({$sortField} AS DECIMAL(20, 8)) < 0 THEN 1 ELSE 0 END");
        } elseif (in_array($sortField, self::LIMIT_SORT_FIELDS, true)) {
            $query->orderByRaw("CASE WHEN {$sortField} IS NULL OR {$sortField} <= 0 OR {$sortField} >= 99999999 THEN 1 ELSE 0 END");
        } elseif ($sortField === 'release_date') {
            $query->orderByRaw("CASE WHEN {$sortField} IS NULL THEN 1 ELSE 0 END");
        }

        if (in_array($sortField, [...self::PRICE_SORT_FIELDS, ...self::LIMIT_SORT_FIELDS], true)) {
            $query->orderByRaw("COALESCE(CAST({$sortField} AS DECIMAL(20, 8)), 0) {$direction}");
        } else {
            $query->orderBy($sortField, $direction);
        }

        return $query
            ->orderBy('id')
            ->paginate($perPage);
    }

    /** @param Builder<AiModel> $query */
    private function applyProviderScope(Builder $query): void
    {
        if ($this->provider !== null) {
            $query->whereBelongsTo($this->provider, 'provider');
        } elseif ($this->providerFilter !== '') {
            $query->whereHas('provider', fn (Builder $query) => $query->where('slug', $this->providerFilter));
        }
    }

    /** @return list<string> */
    private function searchTerms(): array
    {
        return preg_split('/[\s-]+/u', $this->search, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }
}
