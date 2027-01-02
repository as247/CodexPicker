<?php

namespace Tests\Feature;

use App\Models\AgentConfig;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AgentConfigApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_missing_config_returns_404_json_error(): void
    {
        $expectedError = 'Invalid config please visit '.url('/').' to generate another config';

        $this->getJson('/api/v1/config/INVALIDCONFIGID123')
            ->assertNotFound()
            ->assertExactJson([
                'error' => $expectedError,
            ]);

        $this->getJson('/api/v1/config/INVALIDCONFIGID123/models')
            ->assertNotFound()
            ->assertExactJson([
                'error' => $expectedError,
            ]);
    }

    public function test_show_reports_live_model_count_as_intersection_of_selection_and_live_models(): void
    {
        $config = AgentConfig::query()->create([
            'provider_name' => 'Test Provider',
            'provider_api' => 'https://api.example.com/v1',
            'model_ids' => [3, 2, 1],
            'live_model_ids' => [1, 3, 99],
        ]);

        $this->assertSame([3, 1], $config->getLiveModelIds());

        $this->getJson('/api/v1/config/'.$config->id)
            ->assertOk()
            ->assertJsonPath('provider.name', 'Test Provider')
            ->assertJsonPath('provider.api', 'https://api.example.com/v1')
            ->assertJsonPath('provider.live_models', 2);
    }

    public function test_show_falls_back_to_the_full_selection_when_no_model_is_marked_live(): void
    {
        $config = AgentConfig::query()->create([
            'provider_name' => 'Test Provider',
            'provider_api' => 'https://api.example.com/v1',
            'model_ids' => [3, 2, 1],
            'live_model_ids' => [],
        ]);

        $this->getJson('/api/v1/config/'.$config->id)
            ->assertOk()
            ->assertJsonPath('provider.live_models', 3);
    }
}
