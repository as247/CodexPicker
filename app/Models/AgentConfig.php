<?php

namespace App\Models;

use Database\Factories\AgentConfigFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property string|null $id
 * @property string $agent
 * @property list<int>|null $model_ids
 * @property list<int>|null $live_model_ids
 * @property string|null $provider_name
 * @property string|null $provider_api
 * @property bool $probe_models
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class AgentConfig extends Model
{
    /** @use HasFactory<AgentConfigFactory> */
    use HasFactory;

    use Prunable;

    protected $fillable = [
        'agent', 'model_ids', 'live_model_ids', 'provider_name', 'provider_api', 'probe_models',
    ];

    protected $guarded = [];

    protected $keyType = 'string';

    public $incrementing = false;

    public function getRouteKeyName(): string
    {
        return 'id';
    }

    protected function casts(): array
    {
        return [
            'model_ids' => 'array',
            'live_model_ids' => 'array',
            'probe_models' => 'boolean',
        ];
    }

    /**
     * Model IDs shared by the selection and the live probe results,
     * in selection order. Falls back to the full selection when no
     * probe has marked any model as live.
     *
     * @return list<int>
     */
    public function getLiveModelIds(): array
    {
        $modelIds = array_map('intval', $this->model_ids ?? []);
        $liveModelIds = array_map('intval', $this->live_model_ids ?? []);

        if ($liveModelIds === []) {
            return array_values(array_unique($modelIds));
        }

        return array_values(array_intersect($modelIds, $liveModelIds));
    }

    protected static function booted(): void
    {
        static::creating(function (AgentConfig $config): void {
            if ($config->id === null) {
                $config->id = (string) Str::ulid();
            }
        });
    }

    /** @return Builder<static> */
    public function prunable(): Builder
    {
        return static::query()->where('updated_at', '<', now()->subMonths(1));
    }
}
