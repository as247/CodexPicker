<?php

namespace Tests\Feature;

use App\Models\AiModel;
use App\Models\AiProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AiCatalogImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_import_prunes_models_using_the_union_of_both_catalogs(): void
    {
        $disk = Storage::fake('local');
        $disk->put('ai/models-dev.json', json_encode([
            'openrouter' => ['models' => ['models-dev-only' => ['name' => 'Models.dev only']]],
            'other' => ['models' => ['legacy' => ['name' => 'Other legacy']]],
        ], JSON_THROW_ON_ERROR));
        $disk->put('ai/openrouter.json', json_encode([
            'data' => [['id' => 'router-only']],
        ], JSON_THROW_ON_ERROR));
        $provider = AiProvider::query()->create(['slug' => 'openrouter', 'name' => 'OpenRouter']);
        $legacy = AiModel::query()->create(['provider_id' => $provider->id, 'model_id' => 'legacy', 'name' => 'Legacy']);
        $modelsDevOnly = AiModel::query()->create(['provider_id' => $provider->id, 'model_id' => 'models-dev-only', 'name' => 'Old name']);
        $routerOnly = AiModel::query()->create(['provider_id' => $provider->id, 'model_id' => 'router-only', 'name' => 'Router only']);
        $removed = AiProvider::query()->create(['slug' => 'removed', 'name' => 'Removed']);
        AiModel::query()->create(['provider_id' => $removed->id, 'model_id' => 'router-only', 'name' => 'Removed model']);

        $this->artisan('ai:import')->assertSuccessful();

        $this->assertModelMissing($legacy);
        $this->assertModelExists($routerOnly);
        $this->assertDatabaseMissing('ai_models', ['provider_id' => $removed->id]);
        $this->assertDatabaseHas('ai_models', [
            'id' => $modelsDevOnly->id,
            'name' => 'Models.dev only',
            'source' => 'models-dev',
        ]);
        $this->assertDatabaseCount('ai_models', 3);
    }

    public function test_partial_import_preserves_existing_models(): void
    {
        $disk = Storage::fake('local');
        $disk->put('ai/models-dev.json', '{"test-provider":{"models":{}}}');
        $provider = AiProvider::query()->create(['slug' => 'test-provider', 'name' => 'Test Provider']);
        $legacy = AiModel::query()->create(['provider_id' => $provider->id, 'model_id' => 'legacy', 'name' => 'Legacy']);

        $this->artisan('ai:import')->assertSuccessful();
        $this->assertModelExists($legacy);

        $disk->put('ai/openrouter.json', '{"data":[]}');
        $this->artisan('ai:import', ['--source' => 'models-dev'])->assertSuccessful();
        $this->assertModelExists($legacy);
    }

    public function test_openrouter_import_skips_blacklisted_ids_and_prunes_them_after_both_imports(): void
    {
        $disk = Storage::fake('local');
        $aliasId = '~deepseek/deepseek-flash-latest';
        $disk->put('ai/models-dev.json', json_encode([
            'openrouter' => ['models' => [
                $aliasId => ['name' => 'DeepSeek Flash Latest'],
                'shared:batch' => ['name' => 'Shared'],
            ]],
            'kilo' => ['models' => [$aliasId => ['name' => 'DeepSeek Flash Latest']]],
        ], JSON_THROW_ON_ERROR));
        $disk->put('ai/openrouter.json', json_encode([
            'data' => [
                ['id' => $aliasId],
                ['id' => 'vendor/new:batch'],
                ['id' => 'vendor/old:batch'],
                ['id' => 'shared:batch', 'description' => 'OpenRouter description'],
                ['id' => 'vendor/model:batch-preview'],
            ],
        ], JSON_THROW_ON_ERROR));
        $provider = AiProvider::query()->create(['slug' => 'openrouter', 'name' => 'OpenRouter']);
        $alias = AiModel::query()->create(['provider_id' => $provider->id, 'model_id' => $aliasId, 'name' => 'Alias']);
        $batch = AiModel::query()->create(['provider_id' => $provider->id, 'model_id' => 'vendor/old:batch', 'name' => 'Batch']);

        $this->artisan('ai:import', ['--source' => 'openrouter'])->assertSuccessful();
        $this->assertModelExists($alias);
        $this->assertModelExists($batch);
        $this->assertDatabaseMissing('ai_models', ['model_id' => 'vendor/new:batch']);

        $this->artisan('ai:import')->assertSuccessful();
        $this->assertModelMissing($alias);
        $this->assertModelMissing($batch);
        $this->assertDatabaseMissing('ai_models', ['model_id' => 'vendor/new:batch']);
        $this->assertDatabaseHas('ai_models', ['model_id' => 'vendor/model:batch-preview']);
        $this->assertDatabaseMissing('ai_models', ['model_id' => 'shared:batch']);
        $this->assertDatabaseHas('ai_models', [
            'provider_id' => AiProvider::query()->where('slug', 'kilo')->value('id'),
            'model_id' => $aliasId,
        ]);
    }

    public function test_update_prunes_after_both_live_sources_are_available(): void
    {
        $disk = Storage::fake('local');
        $disk->put('ai/models-dev.json', '{"test-provider":{"models":{"legacy":{"name":"Legacy"}}}}');
        $openrouter = '{"data":[{"id":"router-only"}]}';
        $disk->put('ai/openrouter.json', $openrouter);
        $freshCatalog = '{"test-provider":{"models":{"new":{"name":"New"}}}}';
        $provider = AiProvider::query()->create(['slug' => 'test-provider', 'name' => 'Test Provider']);
        $legacy = AiModel::query()->create(['provider_id' => $provider->id, 'model_id' => 'legacy', 'name' => 'Legacy']);
        Http::preventStrayRequests();
        Http::fake([
            'models.dev/*' => Http::response($freshCatalog),
            'openrouter.ai/*' => Http::sequence()->pushStatus(503)->push($openrouter),
        ]);

        $this->artisan('ai:update', ['--force' => true])->assertSuccessful();
        $this->assertModelExists($legacy);
        $this->assertDatabaseHas('ai_models', ['provider_id' => $provider->id, 'model_id' => 'new']);

        $this->artisan('ai:update')->assertSuccessful();
        $this->assertModelMissing($legacy);
        $this->assertDatabaseHas('ai_models', ['model_id' => 'router-only']);
        $this->assertSame($freshCatalog, $disk->get('ai/models-dev.json'));
    }

    public function test_forced_update_prunes_excluded_openrouter_models_when_catalogs_are_unchanged(): void
    {
        $disk = Storage::fake('local');
        $modelsDev = '{"openrouter":{"models":{"~deepseek":{"name":"Alias"}}}}';
        $openrouter = '{"data":[{"id":"~deepseek"},{"id":"vendor/model:batch"},{"id":"vendor/model:BATCH"}]}';
        $disk->put('ai/models-dev.json', $modelsDev);
        $disk->put('ai/openrouter.json', $openrouter);
        $provider = AiProvider::query()->create(['slug' => 'openrouter', 'name' => 'OpenRouter']);
        $alias = AiModel::query()->create(['provider_id' => $provider->id, 'model_id' => '~deepseek', 'name' => 'Alias']);

        Http::preventStrayRequests();
        Http::fake([
            'models.dev/*' => Http::response($modelsDev),
            'openrouter.ai/*' => Http::response($openrouter),
        ]);

        $this->artisan('ai:update')->expectsOutput('AI catalog datasets are unchanged.')->assertSuccessful();
        $this->assertModelExists($alias);

        $this->artisan('ai:update', ['--force' => true])->assertSuccessful();
        $this->assertModelMissing($alias);
        $this->assertDatabaseMissing('ai_models', ['model_id' => 'vendor/model:batch']);
        $this->assertDatabaseHas('ai_models', ['model_id' => 'vendor/model:BATCH']);
    }
    public function test_import_nulls_implausible_context_windows(): void
    {
        $disk = Storage::fake('local');
        $disk->put('ai/models-dev.json', json_encode([
            'test-provider' => ['models' => [
                'zero-context' => ['name' => 'Zero', 'limit' => ['context' => 0, 'output' => 0]],
                'huge-context' => ['name' => 'Huge', 'limit' => ['context' => 99_999_999, 'output' => 99_999_999]],
                'valid-context' => ['name' => 'Valid', 'limit' => ['context' => 128000, 'output' => 1024]],
            ]],
        ], JSON_THROW_ON_ERROR));

        $this->artisan('ai:import', ['--source' => 'models-dev'])->assertSuccessful();

        $this->assertNull(AiModel::query()->where('model_id', 'zero-context')->value('context_window'));
        $this->assertNull(AiModel::query()->where('model_id', 'huge-context')->value('context_window'));
        $this->assertSame(128000, (int) AiModel::query()->where('model_id', 'valid-context')->value('context_window'));
        $this->assertNull(AiModel::query()->where('model_id', 'zero-context')->value('max_output_tokens'));
        $this->assertNull(AiModel::query()->where('model_id', 'huge-context')->value('max_output_tokens'));
        $this->assertSame(1024, (int) AiModel::query()->where('model_id', 'valid-context')->value('max_output_tokens'));

        $provider = AiProvider::query()->create(['slug' => 'openrouter', 'name' => 'OpenRouter']);
        $existing = AiModel::query()->create([
            'provider_id' => $provider->id,
            'model_id' => 'vendor/model',
            'name' => 'Existing',
            'context_window' => 99_999_999,
        ]);
        $disk->put('ai/openrouter.json', json_encode([
            'data' => [['id' => 'vendor/model', 'context_length' => 0]],
        ], JSON_THROW_ON_ERROR));

        $this->artisan('ai:import', ['--source' => 'openrouter'])->assertSuccessful();

        $this->assertNull($existing->fresh()->context_window);
    }

    public function test_update_without_any_cached_catalog_imports_the_reachable_source_only(): void
    {
        $disk = Storage::fake('local');
        $provider = AiProvider::query()->create(['slug' => 'test-provider', 'name' => 'Test Provider']);
        $legacy = AiModel::query()->create(['provider_id' => $provider->id, 'model_id' => 'legacy', 'name' => 'Legacy']);

        Http::preventStrayRequests();
        Http::fake([
            'models.dev/*' => Http::response('{"test-provider":{"models":{"new":{"name":"New"}}}}'),
            'openrouter.ai/*' => Http::response('upstream unavailable', 503),
        ]);

        $this->artisan('ai:update')->assertSuccessful();

        $this->assertModelExists($legacy);
        $this->assertDatabaseHas('ai_models', ['provider_id' => $provider->id, 'model_id' => 'new']);
    }

    public function test_update_fails_when_no_source_is_reachable_and_no_cache_exists(): void
    {
        Storage::fake('local');

        Http::preventStrayRequests();
        Http::fake([
            'models.dev/*' => Http::response('upstream unavailable', 503),
            'openrouter.ai/*' => Http::response('upstream unavailable', 503),
        ]);

        $this->artisan('ai:update')->assertFailed();

        $this->assertDatabaseCount('ai_providers', 0);
        $this->assertDatabaseCount('ai_models', 0);
    }
}
