<?php

namespace App\Services\AiCatalog;

use App\Models\AiModel;
use App\Models\AiProvider;
use Illuminate\Support\Carbon;

class OpenRouterImporter
{
    /**
     * Merge OpenRouter models into the catalog. Existing models-dev rows are
     * kept and only filled where they are null, except pricing which
     * OpenRouter owns. Missing models are created.
     *
     * @param  list<array<string, mixed>>  $models
     * @param  array<int, true>|null  $seenIds
     *
     * @param-out array<int, true>|null  $seenIds
     *
     * @return array{created: int, merged: int}
     */
    public function import(array $models, ?array &$seenIds): array
    {
        $provider = $this->provider();

        $existing = AiModel::query()
            ->where('provider_id', $provider->id)
            ->get()
            ->keyBy('model_id');

        $created = 0;
        $merged = 0;

        foreach ($models as $model) {
            $modelId = $model['id'];

            if (AiModel::isExcludedOpenRouterId($modelId)) {
                continue;
            }

            $attributes = $this->mapModel($model, $provider->id);
            $aiModel = $existing->get($modelId);

            if ($aiModel !== null) {
                $this->mergeIntoExisting($aiModel, $attributes);
                $merged++;
            } else {
                $aiModel = AiModel::query()->create($attributes);
                $existing->put($modelId, $aiModel);
                $created++;
            }

            if ($seenIds !== null) {
                $seenIds[$aiModel->id] = true;
            }
        }

        return ['created' => $created, 'merged' => $merged];
    }

    private function provider(): AiProvider
    {
        // OpenRouter may be absent from models-dev.json; fall back to this definition.
        $fallback = [
            'name' => 'OpenRouter',
            'api' => 'https://openrouter.ai/api/v1',
            'doc' => 'https://openrouter.ai/models',
            'npm' => '@openrouter/ai-sdk-provider',
            'env' => ['OPENROUTER_API_KEY'],
        ];

        return AiProvider::query()->firstOrCreate(['slug' => 'openrouter'], $fallback);
    }

    /**
     * @param  array<string, mixed>  $model
     * @return array<string, mixed>
     */
    private function mapModel(array $model, int $providerId): array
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
            'context_window' => AiModel::validContextWindow($model['context_length'] ?? $topProvider['context_length'] ?? null),
            'max_output_tokens' => AiModel::validMaxOutputTokens($topProvider['max_completion_tokens'] ?? null),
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

    /** @param array<string, mixed> $pricing */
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

            if ($field === 'context_window' || $field === 'max_output_tokens') {
                $validator = $field === 'context_window'
                    ? AiModel::validContextWindow(...)
                    : AiModel::validMaxOutputTokens(...);
                $currentInvalid = $model->{$field} !== null
                    && $validator($model->{$field}) === null;

                if ($value !== null || $currentInvalid) {
                    $updates[$field] = $value;
                }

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
}
