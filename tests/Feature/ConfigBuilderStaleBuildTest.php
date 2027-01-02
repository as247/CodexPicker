<?php

namespace Tests\Feature;

use App\Livewire\Provider\ConfigBuilder;
use App\Models\AgentConfig;
use App\Models\AiProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ConfigBuilderStaleBuildTest extends TestCase
{
    use RefreshDatabase;

    private AgentConfig $config;

    private AiProvider $provider;

    protected function setUp(): void
    {
        parent::setUp();

        $this->provider = AiProvider::query()->create([
            'slug' => 'test-provider',
            'name' => 'Test Provider',
            'api' => 'https://original.example/v1',
        ]);

        $this->config = AgentConfig::query()->create([
            'provider_name' => $this->provider->name,
            'provider_api' => 'https://original.example/v1',
            'model_ids' => [],
        ]);
    }

    private function makeConfigBuilder(): mixed
    {
        return Livewire::test(ConfigBuilder::class)
            ->call('loadConfig', $this->provider->id, $this->config->id);
    }

    public function test_editing_the_api_url_after_build_warns_that_a_rebuild_is_required(): void
    {
        $this->makeConfigBuilder()
            ->set('apiUrl', 'https://api.example.com/v1')
            ->call('build')
            ->assertSet('built', true)
            ->assertSet('builtApiUrl', 'https://api.example.com/v1')
            ->assertDontSee('Config ready.')
            ->assertSee($this->config->id.'.ps1')
            ->assertSee($this->config->id.'.sh')
            ->set('apiUrl', 'https://other.example.com/v1')
            ->assertSet('built', false)
            ->assertSet('builtApiUrl', 'https://api.example.com/v1')
            ->assertSee('API URL changed since the last build.')
            ->assertSee('Rebuild required')
            ->assertDontSee('Config ready.')
            ->assertDontSee($this->config->id.'.ps1')
            ->assertDontSee('Setup command');

        $this->assertSame('https://api.example.com/v1', $this->config->fresh()->provider_api);
    }

    public function test_reverting_the_api_url_to_the_built_value_restores_the_ready_state(): void
    {
        $this->makeConfigBuilder()
            ->set('apiUrl', 'https://api.example.com/v1')
            ->call('build')
            ->set('apiUrl', 'https://other.example.com/v1')
            ->assertSet('built', false)
            ->assertSee('Rebuild required')
            ->set('apiUrl', '  https://api.example.com/v1  ')
            ->assertSet('built', true)
            ->assertDontSee('Config ready.')
            ->assertSee($this->config->id.'.ps1')
            ->assertSee($this->config->id.'.sh')
            ->assertDontSee('API URL changed since the last build.');
    }

    public function test_editing_the_api_url_before_any_build_shows_no_rebuild_warning(): void
    {
        $this->makeConfigBuilder()
            ->set('apiUrl', 'https://other.example.com/v1')
            ->assertSet('built', false)
            ->assertDontSee('API URL changed since the last build.')
            ->assertDontSee('Config ready.');
    }

    public function test_editing_the_api_url_after_a_probe_build_warns_that_a_rebuild_is_required(): void
    {
        $this->makeConfigBuilder()
            ->set('apiUrl', 'https://api.example.com/v1')
            ->call('applyProbeResults', [['model' => 'some-model', 'ok' => true, 'latencyMs' => 12]])
            ->assertSet('built', true)
            ->assertSee($this->config->id.'.ps1')
            ->assertSee($this->config->id.'.sh')
            ->set('apiUrl', 'https://other.example.com/v1')
            ->assertSet('built', false)
            ->assertSee('Rebuild required')
            ->assertDontSee($this->config->id.'.ps1');

        $this->assertSame('https://api.example.com/v1', $this->config->fresh()->provider_api);
    }

    public function test_probe_with_no_live_models_does_not_build_or_show_setup_command(): void
    {
        $this->makeConfigBuilder()
            ->set('apiUrl', 'https://api.example.com/v1')
            ->set('probeTest', true)
            ->call('applyProbeResults', [
                ['model' => 'some-model', 'ok' => false, 'latencyMs' => 12, 'error' => 'HTTP 404'],
            ])
            ->assertHasErrors('probeTest')
            ->assertSee('Probe test found no live models.')
            ->assertSet('built', false)
            ->assertSet('liveCount', 0)
            ->assertDontSee('Setup command')
            ->assertDontSee($this->config->id.'.ps1')
            ->assertDontSee($this->config->id.'.sh')
            ->assertDontSee('Config ready.');

        $this->assertSame('https://original.example/v1', $this->config->fresh()->provider_api);
        $this->assertEmpty($this->config->fresh()->live_model_ids);
    }

    public function test_toggling_probe_test_after_a_build_hides_the_setup_command_until_rebuilt(): void
    {
        $this->makeConfigBuilder()
            ->set('apiUrl', 'https://api.example.com/v1')
            ->call('build')
            ->assertSet('built', true)
            ->assertSee('Setup command')
            ->set('probeTest', true)
            ->assertSet('built', false)
            ->assertDontSee('Setup command')
            ->set('probeTest', false)
            ->assertSet('built', false)
            ->assertDontSee('Setup command')
            ->call('build')
            ->assertSet('built', true)
            ->assertSee('Setup command');
    }

    public function test_probe_console_shows_selected_count_before_probing_and_live_dead_counts_after(): void
    {
        $this->config->update(['model_ids' => [1, 2]]);

        $this->makeConfigBuilder()
            ->set('apiUrl', 'https://api.example.com/v1')
            ->set('probeTest', true)
            ->assertSee('2 selected')
            ->assertSee('Not tested yet - all selected models will be exported')
            ->assertDontSee('0 live')
            ->assertDontSee('0 dead')
            ->call('applyProbeResults', [
                ['model' => 'some-model', 'ok' => true, 'latencyMs' => 12],
                ['model' => 'other-model', 'ok' => false, 'latencyMs' => 12, 'error' => 'HTTP 404'],
            ])
            ->assertSee('1 live')
            ->assertSee('1 dead')
            ->assertDontSee('2 selected');
    }

    public function test_probe_unknown_results_are_not_dead_and_do_not_build_without_a_live_model(): void
    {
        $this->makeConfigBuilder()
            ->set('apiUrl', 'https://api.example.com/v1')
            ->set('probeTest', true)
            ->call('applyProbeResults', [
                ['model' => 'some-model', 'ok' => false, 'outcome' => 'unknown', 'latencyMs' => 10000, 'error' => 'Timeout after 10s'],
            ])
            ->assertHasErrors('probeTest')
            ->assertSet('built', false)
            ->assertSet('liveCount', 0)
            ->assertSet('deadCount', 0)
            ->assertSet('unknownCount', 1)
            ->assertSee('1 unknown')
            ->assertSee('UNKNOWN')
            ->assertDontSee('1 dead')
            ->assertDontSee('Setup command');
    }

    public function test_probe_build_succeeds_with_live_results_alongside_unknown_and_dead_results(): void
    {
        $this->makeConfigBuilder()
            ->set('apiUrl', 'https://api.example.com/v1')
            ->set('probeTest', true)
            ->call('applyProbeResults', [
                ['model' => 'some-model', 'ok' => true, 'outcome' => 'live', 'latencyMs' => 12],
                ['model' => 'other-model', 'ok' => false, 'outcome' => 'unknown', 'error' => 'Failed to fetch'],
                ['model' => 'dead-model', 'ok' => false, 'outcome' => 'dead', 'error' => 'HTTP 404: Not Found'],
            ])
            ->assertHasNoErrors()
            ->assertSet('built', true)
            ->assertSet('liveCount', 1)
            ->assertSet('deadCount', 1)
            ->assertSet('unknownCount', 1)
            ->assertSee('1 unknown')
            ->assertSee('Setup command');
    }
}
