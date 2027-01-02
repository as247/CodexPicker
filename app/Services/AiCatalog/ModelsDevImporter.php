<?php

namespace App\Services\AiCatalog;

use App\Models\AiModel;
use App\Models\AiProvider;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class ModelsDevImporter
{
    /** @var list<string> */
    private const UPSERT_COLUMNS = [
        'name', 'description', 'family', 'context_window', 'max_output_tokens',
        'input_modalities', 'output_modalities', 'supports_reasoning',
        'supports_tools', 'supports_structured_output', 'supports_temperature',
        'open_weights', 'input_price', 'output_price', 'cache_read_price',
        'cache_write_price', 'reasoning_config', 'supported_parameters',
        'pricing_rules', 'release_date', 'last_updated', 'source', 'updated_at',
    ];

    /**
     * @param  array<string, array<string, mixed>>  $providers
     * @param  array<int, true>|null  $seenIds
     *
     * @param-out array<int, true>|null  $seenIds
     *
     * @return list<array{slug: string, count: int}>
     */
    public function import(array $providers, ?array &$seenIds): array
    {
        $summaries = [];

        foreach ($providers as $slug => $provider) {
            $providerModel = AiProvider::query()->updateOrCreate(
                ['slug' => $slug],
                [
                    'name' => $provider['name'] ?? Str::headline($slug),
                    'api' => $provider['api'] ?? null,
                    'doc' => $provider['doc'] ?? null,
                    'npm' => $provider['npm'] ?? null,
                    'env' => $provider['env'] ?? null,
                ],
            );

            $rows = [];
            $now = now();

            foreach ($provider['models'] as $modelKey => $model) {
                if ($slug === 'openrouter' && AiModel::isExcludedOpenRouterId($modelKey)) {
                    continue;
                }

                $rows[] = $this->mapModel($model, $providerModel->id, $now, $modelKey);
            }

            foreach (array_chunk($rows, 500) as $chunk) {
                AiModel::upsert($chunk, ['provider_id', 'model_id'], self::UPSERT_COLUMNS);

                if ($seenIds !== null) {
                    $this->recordSeenIds($seenIds, $providerModel->id, $chunk);
                }
            }

            $summaries[] = ['slug' => $slug, 'count' => count($rows)];
        }

        return $summaries;
    }

    /**
     * Bulk upsert returns the affected row count, so fetch the primary keys
     * in one query per batch.
     *
     * @param  array<int, true>  $seenIds
     * @param  list<array<string, mixed>>  $chunk
     */
    private function recordSeenIds(array &$seenIds, int $providerId, array $chunk): void
    {
        $ids = AiModel::query()
            ->where('provider_id', $providerId)
            ->whereIn('model_id', array_column($chunk, 'model_id'))
            ->pluck('id');

        foreach ($ids as $id) {
            $seenIds[(int) $id] = true;
        }
    }

    /**
     * @param  array<string, mixed>  $model
     * @return array<string, mixed>
     */
    private function mapModel(array $model, int $providerId, string $now, string $modelKey): array
    {
        $limit = (array) ($model['limit'] ?? []);
        $cost = (array) ($model['cost'] ?? []);
        $reasoningOptions = $model['reasoning_options'] ?? [];
        $efforts = collect((array) $reasoningOptions)
            ->filter(fn (array $option): bool => ($option['type'] ?? null) === 'effort')
            ->flatMap(fn (array $option): array => $option['values'] ?? [])
            ->values()
            ->all();
        $defaultEffort = in_array('medium', $efforts, true)
            ? 'medium'
            : ($efforts[0] ?? null);

        return [
            'provider_id' => $providerId,
            'model_id' => $modelKey,
            'name' => $model['name'] ?? $model['id'],
            'description' => $model['description'] ?? null,
            'family' => $model['family'] ?? null,
            'input_modalities' => isset($model['modalities']['input']) ? json_encode($model['modalities']['input']) : null,
            'output_modalities' => isset($model['modalities']['output']) ? json_encode($model['modalities']['output']) : null,
            'context_window' => AiModel::validContextWindow($limit['context'] ?? null),
            'max_output_tokens' => AiModel::validMaxOutputTokens($limit['output'] ?? null),
            'supports_reasoning' => (bool) ($model['reasoning'] ?? false),
            'supports_tools' => (bool) ($model['tool_call'] ?? false),
            'supports_structured_output' => (bool) ($model['structured_output'] ?? false),
            'supports_temperature' => (bool) ($model['temperature'] ?? false),
            'open_weights' => (bool) ($model['open_weights'] ?? false),
            'input_price' => $cost['input'] ?? null,
            'output_price' => $cost['output'] ?? null,
            'cache_read_price' => $cost['cache_read'] ?? null,
            'cache_write_price' => isset($cost['cache_write']) && is_scalar($cost['cache_write']) ? $cost['cache_write'] : null,
            'reasoning_config' => json_encode([
                'options' => $reasoningOptions,
                'default_effort' => $defaultEffort,
                'supported_efforts' => $efforts,
            ]),
            'supported_parameters' => null,
            'pricing_rules' => isset($cost['tiers']) || isset($cost['context_over_200k']) ? json_encode([
                'tiers' => $cost['tiers'] ?? null,
                'context_over_200k' => $cost['context_over_200k'] ?? null,
            ]) : null,
            'release_date' => Carbon::parse($model['release_date'] ?? null),
            'last_updated' => Carbon::parse($model['last_updated'] ?? null),
            'source' => 'models-dev',
            'created_at' => $now,
            'updated_at' => $now,
        ];
    }
}
