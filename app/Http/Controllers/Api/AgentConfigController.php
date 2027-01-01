<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AgentConfig;
use App\Models\AiModel;
use App\Resources\CodexModelResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;

class AgentConfigController extends Controller
{
    public function show(string $config): JsonResponse
    {
        $config = AgentConfig::query()->find($config);

        if ($config === null) {
            return $this->invalidConfigResponse();
        }

        $models = $this->resolveModels($config);
        $reasoningEfforts = $models
            ->flatMap(fn (AiModel $model): array => (array) ($model->reasoning_config['supported_efforts'] ?? []))
            ->filter(fn (string $effort): bool => $effort !== '')
            ->unique()
            ->values();

        return response()->json([
            'provider' => [
                'name' => $config->provider_name,
                'api' => $config->provider_api,
            ],
            'reasoning_efforts' => $reasoningEfforts,
        ]);
    }

    public function models(string $config): JsonResponse
    {
        $config = AgentConfig::query()->find($config);

        if ($config === null) {
            return $this->invalidConfigResponse();
        }

        $models = $this->resolveModels($config);

        $payload = [
            'models' => $models
                ->map(fn (AiModel $model) => (new CodexModelResource($model))->toArray(request()))
                ->values()
                ->all(),
        ];

        return response()->json($payload, options: JSON_PRETTY_PRINT);
    }

    private function invalidConfigResponse(): JsonResponse
    {
        $siteUrl = rtrim((string) config('app.url'), '/');

        return response()->json([
            'error' => 'Invalid config please visit '.$siteUrl.' to generate another config',
        ], 404);
    }

    /**
     * @return Collection<int, AiModel>
     */
    private function resolveModels(AgentConfig $config): Collection
    {
        $modelIds = $config->model_ids ?? [];
        $liveModelIds = $config->live_model_ids ?? [];

        if ($liveModelIds !== []) {
            $modelIds = array_intersect($modelIds, $liveModelIds);
        }

        if ($modelIds === []) {
            return collect();
        }

        $positions = array_flip(array_unique($modelIds));

        return AiModel::query()
            ->with('provider:id,slug')
            ->whereIn('id', $modelIds)
            ->get()
            ->sortBy(fn (AiModel $model): int => $positions[$model->id]);
    }
}
