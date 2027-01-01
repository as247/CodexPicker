<?php

namespace App\Services\AiCatalog;

use App\Models\AiModel;

class MissingModelPruner
{
    /**
     * Delete models that existed before the import but were not seen in
     * either catalog.
     *
     * @param  list<int>  $existingIds
     * @param  array<int, true>  $seenIds
     */
    public function prune(array $existingIds, array $seenIds): int
    {
        $missingIds = array_keys(array_diff_key(array_fill_keys($existingIds, true), $seenIds));
        $deleted = 0;

        foreach (array_chunk($missingIds, 500) as $ids) {
            $deleted += AiModel::query()->whereKey($ids)->delete();
        }

        return $deleted;
    }
}
