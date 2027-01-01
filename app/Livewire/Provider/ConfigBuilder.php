<?php

namespace App\Livewire\Provider;

use App\Models\AgentConfig;
use App\Models\AiModel;
use App\Models\AiProvider;
use Flux\Flux;
use Illuminate\Support\Collection;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

class ConfigBuilder extends Component
{
    #[Locked]
    public ?int $providerId = null;

    #[Locked]
    public ?string $configId = null;

    #[Locked]
    public ?string $providerName = null;

    /** @var list<int|string> */
    #[Locked]
    public array $modelIds = [];

    public string $apiUrl = '';

    public bool $probeTest = false;

    public bool $built = false;

    /** @var list<array{model: string, status: string, latency_ms?: int|null, error?: string|null}> */
    public array $results = [];

    public int $liveCount = 0;

    public int $deadCount = 0;

    public ?AgentConfig $config = null;

    #[On('load-codex-config')]
    public function loadConfig(AiProvider $provider, AgentConfig $config): void
    {
        $this->providerId = $provider->id;
        $this->providerName = $provider->name;
        $this->apiUrl = $config->provider_api ?? $provider->api ?? '';
        $this->configId = $config->id;
        $this->config = $config;
        $this->modelIds = $config->model_ids ?? [];
        Flux::modal('build-codex-config')->show();
    }

    public function updatedApiUrl(string $value): void
    {
        if ($this->config !== null) {
            $this->config->update(['provider_api' => $value]);
        }
    }

    public function build(): void
    {
        $this->validate([
            'apiUrl' => ['required', 'string', 'url', 'regex:/^https?:\/\//i'],
        ]);

        $this->reset('results', 'liveCount', 'deadCount');
        $this->built = false;

        if ($this->probeTest) {
            $this->dispatch(
                'run-probe-test',
                models: $this->selectedModelLabels()->values()->all(),
                endpoint: $this->responsesEndpoint(),
            );

            return;
        }

        $liveModelIds = collect($this->modelIds)
            ->map(fn (int|string $id): int => (int) $id)
            ->unique()
            ->values()
            ->all();

        $this->liveCount = count($liveModelIds);
        $this->deadCount = 0;

        if ($this->config !== null) {
            $this->config->update([
                'live_model_ids' => $liveModelIds,
            ]);
        }

        $this->built = true;
    }

    /** @param list<array{model?: mixed, ok?: mixed, latencyMs?: mixed, error?: mixed}> $results */
    #[On('probe-test-results')]
    public function applyProbeResults(array $results = []): void
    {
        $this->results = [];
        $this->liveCount = 0;
        $this->deadCount = 0;

        foreach ($results as $result) {
            $ok = ($result['ok'] ?? false) === true;

            $this->results[] = [
                'model' => (string) ($result['model'] ?? ''),
                'status' => $ok ? 'live' : 'dead',
                'latency_ms' => isset($result['latencyMs']) ? (int) $result['latencyMs'] : null,
                'error' => $ok ? null : (isset($result['error']) ? (string) $result['error'] : null),
            ];

            if ($ok) {
                $this->liveCount++;
            } else {
                $this->deadCount++;
            }
        }

        $liveKeys = collect($this->results)
            ->filter(fn (array $result): bool => $result['status'] === 'live')
            ->pluck('model')
            ->all();

        $liveModelIds = AiModel::query()
            ->whereIn('model_id', $liveKeys)
            ->whereIn('id', $this->modelIds)
            ->pluck('id')
            ->all();

        if ($this->config !== null) {
            $this->config->update(['live_model_ids' => $liveModelIds]);
        }

        $this->built = true;
    }

    /** @return array{modelCount: int, modelLabels: Collection<int, non-falsy-string>, setupCommands: array{windows: string, linux: string}} */
    public function with(): array
    {
        return [
            'modelCount' => count($this->modelIds),
            'modelLabels' => $this->selectedModelLabels(),
            'setupCommands' => $this->setupCommands(),
        ];
    }

    /** @return array{windows: string, linux: string} */
    protected function setupCommands(): array
    {
        $configId = $this->configId ?? '{config_id}';

        return [
            'windows' => sprintf('& ([scriptblock]::Create((irm "%s"))) %s', url('setup.ps1'), $configId),
            'linux' => sprintf(
                'curl -fsSL %s | bash -s -- %s',
                url('setup.sh'),
                escapeshellarg($configId)
            ),
        ];
    }

    /** @return Collection<int, non-falsy-string> */
    protected function selectedModelLabels(): Collection
    {
        $models = AiModel::query()
            ->whereIn('id', $this->modelIds)
            ->get()
            ->keyBy(fn (AiModel $model): int => $model->id);

        return collect($this->modelIds)
            ->map(fn (int|string $id): ?string => $models->get((int) $id)?->model_id)
            ->filter()
            ->values();
    }

    protected function responsesEndpoint(): string
    {
        $base = rtrim($this->apiUrl, '/');

        return preg_match('#/responses$#i', $base)
            ? $base
            : $base.'/responses';
    }
}
