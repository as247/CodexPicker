<?php

namespace Tests\Feature;

use App\Livewire\Provider\ConfigBuilder;
use App\Models\AgentConfig;
use App\Models\AiProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ConfigBuilderApiUrlValidationTest extends TestCase
{
    use RefreshDatabase;

    private AgentConfig $config;

    protected function setUp(): void
    {
        parent::setUp();

        $provider = AiProvider::query()->create([
            'slug' => 'test-provider',
            'name' => 'Test Provider',
            'api' => 'https://original.example/v1',
        ]);

        $this->config = AgentConfig::query()->create([
            'provider_name' => $provider->name,
            'provider_api' => 'https://original.example/v1',
            'model_ids' => [],
        ]);
    }

    private function makeConfigBuilder(AgentConfig $config): mixed
    {
        $provider = AiProvider::query()->where('slug', 'test-provider')->sole();

        return Livewire::test(ConfigBuilder::class)
            ->call('loadConfig', $provider->id, $config->id);
    }

    public function test_typing_an_api_url_does_not_persist_it(): void
    {
        $this->makeConfigBuilder($this->config)
            ->set('apiUrl', 'https://attacker.example/v1')
            ->assertSet('apiUrl', 'https://attacker.example/v1');

        $this->assertSame('https://original.example/v1', $this->config->fresh()->provider_api);
    }

    public function test_build_persists_a_valid_https_url_trimmed(): void
    {
        $this->makeConfigBuilder($this->config)
            ->set('apiUrl', '  https://api.example.com/v1  ')
            ->call('build')
            ->assertHasNoErrors()
            ->assertSet('built', true);

        $this->assertSame('https://api.example.com/v1', $this->config->fresh()->provider_api);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function loopbackHttpProvider(): array
    {
        return [
            'localhost' => ['http://localhost:11434/v1'],
            'ipv4 loopback' => ['http://127.0.0.1:11434/v1'],
            'ipv6 loopback' => ['http://[::1]:11434/v1'],
        ];
    }

    #[DataProvider('loopbackHttpProvider')]
    public function test_build_accepts_loopback_http_urls(string $url): void
    {
        $this->makeConfigBuilder($this->config)
            ->set('apiUrl', $url)
            ->call('build')
            ->assertHasNoErrors();

        $this->assertSame($url, $this->config->fresh()->provider_api);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function invalidApiUrlProvider(): array
    {
        return [
            'plain http remote' => ['http://api.example.com/v1'],
            'not a url' => ['not-a-url'],
            'empty' => [''],
            'embedded credentials' => ['https://user:secret@api.example.com/v1'],
            'fragment' => ['https://api.example.com/v1#section'],
            'overlong' => ['https://api.example.com/'.str_repeat('a', 2100)],
        ];
    }

    #[DataProvider('invalidApiUrlProvider')]
    public function test_build_rejects_invalid_api_urls_without_persisting(string $url): void
    {
        $this->makeConfigBuilder($this->config)
            ->set('apiUrl', $url)
            ->call('build')
            ->assertHasErrors('apiUrl')
            ->assertSet('built', false);

        $this->assertSame('https://original.example/v1', $this->config->fresh()->provider_api);
    }

    public function test_probe_results_revalidate_the_api_url_before_persisting(): void
    {
        $this->makeConfigBuilder($this->config)
            ->set('apiUrl', 'http://api.example.com/v1')
            ->call('applyProbeResults', [['model' => 'some-model', 'ok' => true, 'latencyMs' => 12]])
            ->assertHasErrors('apiUrl');

        $this->assertSame('https://original.example/v1', $this->config->fresh()->provider_api);
    }

    public function test_probe_results_persist_a_valid_api_url(): void
    {
        $this->makeConfigBuilder($this->config)
            ->set('apiUrl', 'https://api.example.com/v1')
            ->call('applyProbeResults', [['model' => 'some-model', 'ok' => true, 'latencyMs' => 12]])
            ->assertHasNoErrors()
            ->assertSet('built', true);

        $this->assertSame('https://api.example.com/v1', $this->config->fresh()->provider_api);
    }
}