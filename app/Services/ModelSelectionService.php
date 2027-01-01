<?php

namespace App\Services;

use App\Models\AiModel;
use App\Models\AiProvider;
use Illuminate\Database\Eloquent\Collection;

class ModelSelectionService
{
    /**
     * Resolve selected IDs to models, preserving the order in $selectedIds.
     *
     * @param  list<int|string>  $selectedIds
     * @return Collection<int, AiModel>
     */
    public function resolve(array $selectedIds, ?AiProvider $scopedProvider = null): Collection
    {
        $ids = array_values(array_filter(
            $selectedIds,
            fn (mixed $id): bool => is_numeric($id),
        ));

        if ($ids === []) {
            return new Collection;
        }

        $query = AiModel::query()->with('provider')->whereIntegerInRaw('id', $ids);

        if ($scopedProvider !== null) {
            $query->whereBelongsTo($scopedProvider, 'provider');
        }

        $order = array_flip(array_map(intval(...), $ids));

        return $query->get()
            ->sortBy(fn (AiModel $model): int => $order[$model->id])
            ->values();
    }

    /** @param Collection<int, AiModel> $models */
    public function soleProvider(Collection $models): ?AiProvider
    {
        $provider = $models->first()?->provider;

        if ($provider === null || $models->contains(fn (AiModel $model): bool => $model->provider_id !== $provider->id)) {
            return null;
        }

        return $provider;
    }

    /** @param list<int|string> $selectedIds */
    public function firstProviderId(array $selectedIds, ?AiProvider $scopedProvider = null): ?int
    {
        return $this->resolve($selectedIds, $scopedProvider)->first()?->provider_id;
    }

    /**
     * Keep only the selected models belonging to a single provider.
     *
     * $preferredProviderId is the provider of the selection before it changed,
     * so a newly added model from another provider is discarded. When there
     * was no previous selection, the first newly selected model wins.
     *
     * @param  list<int|string>  $selectedIds
     * @return list<int|string>
     */
    public function restrictToSingleProvider(array $selectedIds, ?int $preferredProviderId, ?AiProvider $scopedProvider = null): array
    {
        $resolved = $this->resolve($selectedIds, $scopedProvider);
        $providerId = $preferredProviderId ?? $resolved->first()?->provider_id;
        $allowedIds = array_flip($resolved->where('provider_id', $providerId)->modelKeys());

        return array_values(array_unique(array_filter(
            $selectedIds,
            fn (mixed $id): bool => is_numeric($id) && isset($allowedIds[$id]),
        )));
    }

    /**
     * @param  list<int|string>  $selectedIds
     * @return list<int|string>
     */
    public function reorder(array $selectedIds, int $from, int $to): array
    {
        if (! isset($selectedIds[$from]) || $to < 0 || $to >= count($selectedIds) || $from === $to) {
            return $selectedIds;
        }

        [$moved] = array_splice($selectedIds, $from, 1);
        array_splice($selectedIds, $to, 0, [$moved]);

        return $selectedIds;
    }

    /**
     * @param  list<int|string>  $selectedIds
     * @return list<int|string>
     */
    public function remove(array $selectedIds, int|string $id): array
    {
        return array_values(array_filter(
            $selectedIds,
            fn (int|string $selectedId): bool => (int) $selectedId !== (int) $id,
        ));
    }

    /**
     * @param  list<int|string>  $selectedIds
     * @param  list<int|string>  $pageIds
     * @return list<int|string>
     */
    public function togglePage(array $selectedIds, array $pageIds): array
    {
        $missing = array_diff($pageIds, $selectedIds);

        return $missing === []
            ? array_values(array_diff($selectedIds, $pageIds))
            : array_merge($selectedIds, $missing);
    }

    /**
     * IDs on the current page that may be toggled. Empty when the page mixes
     * providers and nothing is selected yet, because selecting the page would
     * span more than one provider.
     *
     * @param  Collection<int, AiModel>  $pageModels
     * @return list<int>
     */
    public function pageIds(Collection $pageModels, ?int $selectedProviderId): array
    {
        $models = $pageModels;

        if ($selectedProviderId !== null) {
            $models = $models->where('provider_id', $selectedProviderId);
        } elseif ($models->pluck('provider_id')->unique()->count() > 1) {
            return [];
        }

        return array_map('intval', array_values($models->modelKeys()));
    }
}
