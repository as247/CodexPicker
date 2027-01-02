<?php

namespace App\Livewire\Provider;

use App\Models\AgentConfig;
use App\Models\AiModel;
use App\Models\AiProvider;
use Flux\Flux;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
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

    /**
     * The API URL used by the last successful build.
     *
     * The persisted config (and therefore the setup command, which
     * downloads it by config ID) only reflects this URL. Once the
     * input diverges from it, the built config is stale.
     */
    #[Locked]
    public ?string $builtApiUrl = null;

    /** @var list<array{model: string, status: string, latency_ms?: int|null, error?: string|null}> */
    public array $results = [];

    public int $liveCount = 0;

    public int $deadCount = 0;

    public int $unknownCount = 0;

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
        $this->built = false;
        $this->builtApiUrl = null;
        $this->reset('results', 'liveCount', 'deadCount', 'unknownCount');
        Flux::modal('build-codex-config')->show();
    }

    public function updatedApiUrl(string $value): void
    {
        // Typing only updates component state in memory. The value is
        // validated and persisted in build() / applyProbeResults().
        // A built config stays ready only while the input still matches
        // the URL it was built with, so editing it away marks the build
        // stale (and editing back restores it). Until the next build
        // persists the new URL, the setup command still fetches the
        // config built from the old URL.
        $this->built = $this->builtApiUrl !== null
            && trim($value) === $this->builtApiUrl;
    }

    public function updatedProbeTest(): void
    {
        // Toggling probe test changes what a build would export, so a
        // previously built setup command no longer matches the current
        // settings and must not be shown until the next build.
        $this->built = false;
    }

    public function build(): void
    {
        $this->built = false;

        $this->apiUrl = $this->validatedApiUrl();

        $this->reset('results', 'liveCount', 'deadCount', 'unknownCount');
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
                'provider_api' => $this->apiUrl,
                'live_model_ids' => $liveModelIds,
            ]);
        }

        $this->builtApiUrl = $this->apiUrl;
        $this->built = true;
    }

    /** @param list<array{model?: mixed, ok?: mixed, outcome?: mixed, latencyMs?: mixed, error?: mixed}> $results */
    #[On('probe-test-results')]
    public function applyProbeResults(array $results = []): void
    {
        $this->built = false;

        // Re-validate on this second request so a tampered apiUrl state
        // cannot be persisted through the probe result callback.
        $this->apiUrl = $this->validatedApiUrl();

        $this->results = [];
        $this->liveCount = 0;
        $this->deadCount = 0;
        $this->unknownCount = 0;

        foreach ($results as $result) {
            $ok = ($result['ok'] ?? false) === true;
            $outcome = $result['outcome'] ?? ($ok ? 'live' : 'dead');

            if (! in_array($outcome, ['live', 'dead', 'unknown'], true)) {
                $outcome = $ok ? 'live' : 'dead';
            }

            $this->results[] = [
                'model' => (string) ($result['model'] ?? ''),
                'status' => $outcome,
                'latency_ms' => isset($result['latencyMs']) ? (int) $result['latencyMs'] : null,
                'error' => $outcome === 'live' ? null : (isset($result['error']) ? (string) $result['error'] : null),
            ];

            match ($outcome) {
                'live' => $this->liveCount++,
                'dead' => $this->deadCount++,
                default => $this->unknownCount++,
            };
        }

        if ($this->liveCount === 0) {
            throw ValidationException::withMessages([
                'probeTest' => 'Probe test found no live models. The config was not built and no setup command is available.',
            ]);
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
            $this->config->update([
                'provider_api' => $this->apiUrl,
                'live_model_ids' => $liveModelIds,
            ]);
        }

        $this->builtApiUrl = $this->apiUrl;
        $this->built = true;
    }

    /** @return array{modelCount: int, modelLabels: Collection<int, non-falsy-string>, setupCommands: array{windows: string, linux: string}, apiUrlStale: bool} */
    public function with(): array
    {
        return [
            'modelCount' => count($this->modelIds),
            'modelLabels' => $this->selectedModelLabels(),
            'setupCommands' => $this->setupCommands(),
            'apiUrlStale' => $this->apiUrlChangedSinceBuild(),
        ];
    }

    /** @return array{windows: string, linux: string} */
    protected function setupCommands(): array
    {
        $configId = $this->configId ?? '{config_id}';

        // The config ID is baked into the script served from these URLs, so
        // neither command needs to pass it as an argument any more.
        return [
            'windows' => sprintf('irm "%s" | iex', url($configId.'.ps1')),
            'linux' => sprintf('curl -fsSL %s | bash', url($configId.'.sh')),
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

    /**
     * Validate the provider API URL before it is persisted or used.
     *
     * Rules beyond a plain URL check:
     * - HTTPS is required, except for loopback HTTP endpoints (local providers).
     * - Credentials embedded in the URL (user info) are rejected.
     * - Fragments are rejected because they are never sent to the server.
     * - The length is capped so a config row cannot carry an arbitrary payload.
     */
    protected function validatedApiUrl(): string
    {
        $this->apiUrl = trim($this->apiUrl);

        $this->validate([
            'apiUrl' => ['required', 'string', 'max:2048', 'url'],
        ]);

        $url = $this->apiUrl;
        $parts = parse_url($url);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = trim(strtolower((string) ($parts['host'] ?? '')), '[]');

        $isLoopbackHttp = $scheme === 'http' && in_array($host, ['localhost', '127.0.0.1', '::1'], true);

        if ($scheme !== 'https' && ! $isLoopbackHttp) {
            throw ValidationException::withMessages([
                'apiUrl' => 'The API URL must use HTTPS. HTTP is only allowed for loopback endpoints such as localhost.',
            ]);
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            throw ValidationException::withMessages([
                'apiUrl' => 'The API URL must not contain credentials.',
            ]);
        }

        if (isset($parts['fragment'])) {
            throw ValidationException::withMessages([
                'apiUrl' => 'The API URL must not contain a fragment.',
            ]);
        }

        return $url;
    }

    protected function apiUrlChangedSinceBuild(): bool
    {
        return $this->builtApiUrl !== null
            && trim($this->apiUrl) !== $this->builtApiUrl;
    }

    protected function responsesEndpoint(): string
    {
        $base = rtrim($this->apiUrl, '/');

        return preg_match('#/responses$#i', $base)
            ? $base
            : $base.'/responses';
    }
}
