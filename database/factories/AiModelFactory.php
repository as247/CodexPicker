<?php

namespace Database\Factories;

use App\Models\AiModel;
use App\Models\AiProvider;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AiModel>
 */
class AiModelFactory extends Factory
{
    protected $model = AiModel::class;

    public function definition(): array
    {
        return [
            'provider_id' => AiProvider::factory(),
            'model_id' => 'example/model',
            'name' => 'Example Model',
            'description' => 'Example model used for tests.',
            'context_window' => 128000,
            'supports_reasoning' => false,
            'supports_tools' => false,
            'supports_structured_output' => false,
            'supports_temperature' => false,
            'open_weights' => false,
            'source' => 'all',
        ];
    }
}
