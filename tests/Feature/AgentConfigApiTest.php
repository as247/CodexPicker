<?php

namespace Tests\Feature;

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
}
