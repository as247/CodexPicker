<?php

namespace App\Resources;

use App\Models\AiModel;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;

/**
 * Maps an AiModel record to the Codex model definition format.
 *
 * resources/json/codex-template.json is the output contract: every key of the
 * template is preserved, and fields that AiModel does not have (or that are
 * null) fall back to the template default.
 *
 * @property AiModel $resource
 *
 * @mixin AiModel
 */
class CodexModelResource extends JsonResource
{
    protected string $templateModel = 'gpt-6.2-sol';

    public function __construct(AiModel $resource)
    {
        parent::__construct($resource);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(mixed $request): array
    {
        $defaults = $this->templateDefaults();

        $contextWindow = AiModel::validContextWindow($this->resource->context_window);

        $mapped = [
            'slug' => $this->resource->model_id,
            'display_name' => $this->resource->name,
            'description' => $this->resource->description ?? $this->resource->name,
            'context_window' => intval(0.8 * $contextWindow),
            'max_context_window' => $contextWindow,
            'input_modalities' => $this->inputModalities(),
            'default_reasoning_level' => $this->defaultReasoningLevel(),
            'supported_reasoning_levels' => $this->supportedReasoningLevels(),
            'default_reasoning_summary' => $this->defaultReasoningSummary(),
            'use_responses_lite' => false,
            'tool_call' => $this->resource->supports_tools,
            'tool_mode' => null,
        ];
        if ($this->resource->provider?->slug === 'meta') {
            $mapped['supports_search_tool'] = false;
            $mapped['web_search_tool_type'] = 'text';
            $mapped['apply_patch_tool_type'] = null;
        }

        return $this->mergeWithDefaults($defaults, $mapped);
    }

    /**
     * @param  array<string, mixed>  $defaults
     * @param  array<string, mixed>  $mapped
     * @return array<string, mixed>
     */
    private function mergeWithDefaults(array $defaults, array $mapped): array
    {
        $attributes = $defaults;

        foreach ($mapped as $key => $value) {
            Arr::set($attributes, $key, $value);
        }

        return $attributes;
    }

    /**
     * @return array<string, mixed>
     */
    private function templateDefaults(): array
    {
        $path = resource_path('json/codex-template.json');

        if (! is_file($path)) {
            throw new \RuntimeException('Codex template not found at [resources/json/codex-template.json].');
        }

        $modifiedAt = filemtime($path);

        /** @var array<string, mixed> $defaults */
        $defaults = Cache::rememberForever(
            "codex-template:{$this->templateModel}:{$modifiedAt}",
            function () use ($path): array {
                $contents = file_get_contents($path);

                if ($contents === false) {
                    throw new \RuntimeException('Codex template not found at [resources/json/codex-template.json].');
                }

                /** @var array{models: list<array<string, mixed>>}|null $template */
                $template = json_decode($contents, true);
                $models = $template['models'] ?? [];

                if (! $models) {
                    throw new \RuntimeException('Codex template does not contain a model definition.');
                }

                foreach ($models as $model) {
                    $slug = $model['slug'] ?? '';

                    if ($slug === $this->templateModel) {
                        return $model;
                    }
                }

                throw new \RuntimeException('Model not found.');
            },
        );

        return $defaults;
    }

    /**
     * @return list<string>
     */
    private function inputModalities(): array
    {
        $inputs = (array) ($this->resource->input_modalities ?? []);
        $inputs = array_values(array_intersect($inputs, ['text', 'image', 'audio']));

        return $inputs;
    }

    private function defaultReasoningLevel(): ?string
    {
        if (! $this->resource->supports_reasoning) {
            return 'none';
        }

        return $this->reasoningConfig()['default_effort'] ?? null;
    }

    /**
     * @return list<array{effort: string, description: string}>
     */
    private function supportedReasoningLevels(): array
    {
        $efforts = (array) ($this->reasoningConfig()['supported_efforts'] ?? []);

        if ($efforts === []) {
            return [];
        }

        $descriptions = [
            'none' => 'No reasoning applied',
            'minimal' => 'Very brief reasoning',
            'low' => 'Fast responses with lighter reasoning',
            'medium' => 'Balances speed and reasoning depth for everyday tasks',
            'high' => 'Greater reasoning depth for complex problems',
            'xhigh' => 'Extra high reasoning depth for complex problems',
            'max' => 'Maximum reasoning depth for the hardest problems',
        ];

        return array_values(array_map(
            fn (string $effort): array => ['effort' => $effort, 'description' => $descriptions[$effort] ?? ucfirst($effort).' reasoning'],
            $efforts,
        ));
    }

    private function defaultReasoningSummary(): string
    {
        $efforts = (array) ($this->reasoningConfig()['supported_efforts'] ?? []);

        if ($efforts === [] || ! $this->resource->supports_reasoning) {
            return 'none';
        }

        return 'auto';
    }

    /** @return array<string, mixed> */
    private function reasoningConfig(): array
    {
        return is_array($this->resource->reasoning_config) ? $this->resource->reasoning_config : [];
    }
}
