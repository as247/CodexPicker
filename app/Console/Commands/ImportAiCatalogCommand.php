<?php

namespace App\Console\Commands;

use App\Models\AiModel;
use App\Models\AiProvider;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class ImportAiCatalogCommand extends Command
{
    protected $signature = 'ai:import
        {--source=both : models-dev, openrouter or both}
        {--path= : Base directory containing models-dev.json and openrouter.json}';

    protected $description = 'Import AI catalog datasets and remove missing models when both datasets are available';

    public function handle(): int
    {
        $source = (string) $this->option('source');

        if (! in_array($source, ['models-dev', 'openrouter', 'both'], true)) {
            $this->error("Unknown source [{$source}]. Use models-dev, openrouter or both.");

            return self::FAILURE;
        }

        $basePath = (string) ($this->option('path') ?: Storage::disk('local')->path('ai'));

        $providers = $source !== 'openrouter' ? $this->readCatalog($basePath.'/models-dev.json') : null;
        $openrouter = $source !== 'models-dev' ? $this->readCatalog($basePath.'/openrouter.json') : null;

        DB::transaction(function () use ($providers, $openrouter): void {
            $complete = $providers !== null && $openrouter !== null;
            $existingIds = $complete ? AiModel::query()->pluck('id')->all() : [];
            $allUpdatedOrCreatedIds = $complete ? [] : null;

            if ($providers !== null) {
                $this->importModelsDev($providers, $allUpdatedOrCreatedIds);
            }
            if ($openrouter !== null) {
                $this->importOpenrouter($openrouter['data'], $allUpdatedOrCreatedIds);
            }
            if ($allUpdatedOrCreatedIds !== null) {
                $missingIds = array_keys(array_diff_key(array_fill_keys($existingIds, true), $allUpdatedOrCreatedIds));
                $deleted = $this->deleteMissingModels($missingIds);
                $this->info("Removed {$deleted} models missing from both catalogs.");
            }
        });

        $this->info('Done. Providers: '.AiProvider::query()->count().', models: '.AiModel::query()->count().'.');

        return self::SUCCESS;
    }

    /** @return array<string, mixed>|null */
    private function readCatalog(string $path): ?array
    {
        $filename = basename($path);
        if (! is_file($path)) {
            $this->warn("Skipping {$filename}: file [{$path}] not found.");

            return null;
        }

        $data = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        $valid = $filename === 'openrouter.json'
            ? is_array($data['data'] ?? null) && array_is_list($data['data'])
                && collect($data['data'])->every(fn ($model): bool => is_string($model['id'] ?? null) && $model['id'] !== '')
            : is_array($data) && $data !== [] && ! array_is_list($data)
                && collect($data)->every(fn ($provider): bool => is_array($provider['models'] ?? null));
        if (! $valid) {
            throw new RuntimeException("Unexpected catalog structure in [{$path}].");
        }

        $this->info("Importing providers and models from [{$path}]...");

        return $data;
    }

    /**
     * @param  array<string, array<string, mixed>>  $providers
     * @param  array<int, true>|null  $allUpdatedOrCreatedIds
     *
     * @param-out array<int, true>|null  $allUpdatedOrCreatedIds
     */
    private function importModelsDev(array $providers, ?array &$allUpdatedOrCreatedIds): void
    {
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

                $rows[] = $this->mapModelsDevModel($model, $providerModel->id, $now, $modelKey);
            }

            foreach (array_chunk($rows, 500) as $chunk) {
                AiModel::upsert(
                    $chunk,
                    ['provider_id', 'model_id'],
                    $this->upsertColumns(),
                );

                if ($allUpdatedOrCreatedIds !== null) {
                    // Bulk upsert returns the affected row count, so fetch the primary keys in one query per batch.
                    $ids = AiModel::query()
                        ->where('provider_id', $providerModel->id)
                        ->whereIn('model_id', array_column($chunk, 'model_id'))
                        ->pluck('id');

                    foreach ($ids as $id) {
                        $allUpdatedOrCreatedIds[(int) $id] = true;
                    }
                }
            }

            $this->line(sprintf(
                '  %s: %d models',
                $slug,
                count($rows),
            ));
        }
    }

    /**
     * @param  array<string, mixed>  $model
     * @return array<string, mixed>
     */
    private function mapModelsDevModel(array $model, int $providerId, string $now, string $modelKey): array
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
            'context_window' => $limit['context'] ?? null,
            'max_output_tokens' => $limit['output'] ?? null,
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

    /**
     * @param  list<array<string, mixed>>  $models
     * @param  array<int, true>|null  $allUpdatedOrCreatedIds
     *
     * @param-out array<int, true>|null  $allUpdatedOrCreatedIds
     */
    private function importOpenrouter(array $models, ?array &$allUpdatedOrCreatedIds): void
    {
        $provider = $this->openrouterProvider();

        $created = 0;
        $merged = 0;

        foreach ($models as $model) {
            $modelId = $model['id'];
            if (AiModel::isExcludedOpenRouterId($modelId)) {
                continue;
            }

            $attributes = $this->mapOpenrouterModel($model, $provider->id);
            $aiModel = AiModel::query()
                ->where('provider_id', $provider->id)
                ->where('model_id', $modelId)->first();

            if ($aiModel !== null) {
                $this->mergeIntoExisting($aiModel, $attributes);
                $merged++;
            } else {
                $aiModel = AiModel::query()->create($attributes);
                $created++;
            }

            if ($allUpdatedOrCreatedIds !== null) {
                $allUpdatedOrCreatedIds[$aiModel->id] = true;
            }
        }

        $this->line("  openrouter: {$created} created, {$merged} merged with models-dev.json entries.");
    }

    /** @param list<int> $missingIds */
    private function deleteMissingModels(array $missingIds): int
    {
        $deleted = 0;

        foreach (array_chunk($missingIds, 500) as $ids) {
            $deleted += AiModel::query()->whereKey($ids)->delete();
        }

        return $deleted;
    }

    private function openrouterProvider(): AiProvider
    {
        // OpenRouter may be absent from models-dev.json; fall back to this definition.
        $fallback = [
            'slug' => 'openrouter',
            'name' => 'OpenRouter',
            'api' => 'https://openrouter.ai/api/v1',
            'doc' => 'https://openrouter.ai/models',
            'npm' => '@openrouter/ai-sdk-provider',
            'env' => ['OPENROUTER_API_KEY'],
        ];

        return AiProvider::query()->firstOrCreate(
            ['slug' => 'openrouter'],
            collect($fallback)->except('slug')->all(),
        );
    }

    /**
     * @param  array<string, mixed>  $model
     * @return array<string, mixed>
     */
    private function mapOpenrouterModel(array $model, int $providerId): array
    {
        $pricing = $model['pricing'] ?? [];
        $architecture = $model['architecture'] ?? [];
        $topProvider = $model['top_provider'] ?? [];
        $reasoning = $model['reasoning'] ?? [];
        $parameters = $model['supported_parameters'] ?? [];
        $efforts = array_values((array) ($reasoning['supported_efforts'] ?? []));
        $defaultEffort = $reasoning['default_effort'] ?? null;
        $inputModalities = $architecture['input_modalities'] ?? ['text'];

        return [
            'provider_id' => $providerId,
            'model_id' => $model['id'],
            'name' => $model['name'] ?? $model['id'],
            'description' => $model['description'] ?? null,
            'family' => null,
            'input_modalities' => $inputModalities,
            'output_modalities' => $architecture['output_modalities'] ?? ['text'],
            'context_window' => $model['context_length'] ?? $topProvider['context_length'] ?? null,
            'max_output_tokens' => $topProvider['max_completion_tokens'] ?? null,
            // OpenRouter signals reasoning via mandatory reasoning or supported parameters.
            'supports_reasoning' => (bool) ($reasoning['mandatory'] ?? false)
                || in_array('reasoning', $parameters, true)
                || in_array('include_reasoning', $parameters, true),
            'supports_structured_output' => in_array('structured_outputs', $parameters, true),
            'supports_temperature' => in_array('temperature', $parameters, true),
            'supports_tools' => in_array('tools', $parameters, true),
            // Models published on Hugging Face are treated as open weights.
            'open_weights' => ($model['hugging_face_id'] ?? null) !== null,
            // OpenRouter pricing is per token; columns store per million tokens like models-dev.json.
            'input_price' => isset($pricing['prompt']) ? (string) ((float) $pricing['prompt'] * 1_000_000) : null,
            'output_price' => isset($pricing['completion']) ? (string) ((float) $pricing['completion'] * 1_000_000) : null,
            'cache_read_price' => isset($pricing['input_cache_read']) ? (string) ((float) $pricing['input_cache_read'] * 1_000_000) : null,
            'cache_write_price' => $this->cacheWriteCost($pricing),
            'reasoning_config' => $reasoning !== [] || $efforts !== [] || $defaultEffort !== null ? array_merge($reasoning, [
                'supported_efforts' => $efforts,
                'default_effort' => $defaultEffort,
            ]) : null,
            'supported_parameters' => $parameters,
            'pricing_rules' => $pricing,
            'release_date' => isset($model['created'])
                ? Carbon::createFromTimestamp((int) $model['created'])->toDateString()
                : null,
            'last_updated' => null,
            'source' => 'openrouter',
        ];
    }

    /**
     * @param  array<string, mixed>  $pricing
     */
    private function cacheWriteCost(array $pricing): ?string
    {
        $write = $pricing['input_cache_write'] ?? $pricing['input_cache_write_1h'] ?? null;

        return $write !== null ? (string) ((float) $write * 1_000_000) : null;
    }

    /**
     * Fill only null fields from the models-dev.json row; OpenRouter stays the
     * authoritative source for its own pricing and capabilities.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function mergeIntoExisting(AiModel $model, array $attributes): void
    {
        $updates = [];

        foreach ($attributes as $field => $value) {
            if (in_array($field, ['provider_id', 'model_id', 'source'], true)) {
                continue;
            }

            // OpenRouter is the authoritative source for its own data.
            if ($field === 'input_price' || $field === 'output_price') {
                if ($value !== null) {
                    $updates[$field] = $value;
                }

                continue;
            }

            if ($model->{$field} === null && $value !== null) {
                $updates[$field] = $value;
            }
        }

        $updates['updated_at'] = now();

        $model->fill($updates)->save();
    }

    /**
     * @return list<string>
     */
    private function upsertColumns(): array
    {
        return [
            'name', 'description', 'family', 'context_window', 'max_output_tokens',
            'input_modalities', 'output_modalities', 'supports_reasoning',
            'supports_tools', 'supports_structured_output', 'supports_temperature',
            'open_weights', 'input_price', 'output_price', 'cache_read_price',
            'cache_write_price', 'reasoning_config', 'supported_parameters',
            'pricing_rules', 'release_date', 'last_updated', 'source', 'updated_at',
        ];
    }
}
