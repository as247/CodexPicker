<?php

namespace Tests\Feature;

use App\Livewire\ModelsPage;
use App\Models\AgentConfig;
use App\Models\AiModel;
use App\Models\AiProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ProviderModelSelectionTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_openrouter_models_link_to_their_model_pages_in_a_new_tab(): void
    {
        $openRouter = AiProvider::query()->create(['slug' => 'openrouter', 'name' => 'OpenRouter']);
        $otherProvider = AiProvider::query()->create(['slug' => 'test-provider', 'name' => 'Test Provider']);
        $model = ['name' => 'GLM 5.3 (free)', 'model_id' => 'z-ai/glm-5.3:free'];

        $openRouter->models()->create($model);
        $otherProvider->models()->create($model);

        $href = 'href="https://openrouter.ai/z-ai/glm-5.3:free"';

        Livewire::test(ModelsPage::class, ['slug' => $openRouter->slug])
            ->assertSeeHtml($href.' target="_blank" rel="noopener"');

        Livewire::test(ModelsPage::class, ['slug' => $otherProvider->slug])
            ->assertSee($model['name'])
            ->assertDontSeeHtml($href);
    }

    public function test_config_catalog_uses_the_reordered_model_selection(): void
    {
        $provider = AiProvider::query()->create(['slug' => 'test-provider', 'name' => 'Test Provider']);
        $first = $provider->models()->create(['name' => 'First Model', 'model_id' => 'first-model']);
        $second = $provider->models()->create(['name' => 'Second Model', 'model_id' => 'second-model']);
        $third = $provider->models()->create(['name' => 'Third Model', 'model_id' => 'third-model']);

        $component = Livewire::test(ModelsPage::class, ['slug' => $provider->slug])
            ->set('selected', [(string) $first->id, (string) $second->id, (string) $third->id])
            ->call('reorder', 2, 0)
            ->call('createAgentConfig');

        $config = AgentConfig::query()->sole();
        $response = $this->getJson(route('api.v1.config.models', $config))->assertOk();

        $this->assertSame(
            ['third-model', 'first-model', 'second-model'],
            $component->viewData('selectedModels')->pluck('model_id')->all(),
        );
        $this->assertSame(['third-model', 'first-model', 'second-model'], array_column($response->json('models'), 'slug'));
    }

    public function test_config_catalog_filters_live_models_in_selection_order_and_falls_back_when_empty(): void
    {
        $provider = AiProvider::query()->create(['slug' => 'test-provider', 'name' => 'Test Provider']);
        $first = $provider->models()->create(['name' => 'First Model', 'model_id' => 'first-model']);
        $second = $provider->models()->create(['name' => 'Second Model', 'model_id' => 'second-model']);
        $third = $provider->models()->create(['name' => 'Third Model', 'model_id' => 'third-model']);
        $unselected = $provider->models()->create(['name' => 'Unselected Model', 'model_id' => 'unselected-model']);

        $config = AgentConfig::query()->create([
            'model_ids' => [$third->id, $second->id, $first->id],
            'live_model_ids' => [$first->id, $third->id, $unselected->id],
        ]);
        $url = route('api.v1.config.models', $config);

        $response = $this->getJson($url)->assertOk();
        $this->assertSame(['third-model', 'first-model'], array_column($response->json('models'), 'slug'));

        $config->update(['live_model_ids' => []]);

        $response = $this->getJson($url)->assertOk();
        $this->assertSame(['third-model', 'second-model', 'first-model'], array_column($response->json('models'), 'slug'));
    }

    public function test_price_sort_keeps_models_without_a_price_last_in_both_directions(): void
    {
        $provider = AiProvider::query()->create(['slug' => 'test-provider', 'name' => 'Test Provider']);
        $provider->models()->create(['name' => 'Expensive', 'model_id' => 'expensive', 'input_price' => '5']);
        $provider->models()->create(['name' => 'Priceless', 'model_id' => 'priceless']);
        $provider->models()->create(['name' => 'Cheap', 'model_id' => 'cheap', 'input_price' => '1']);
        $provider->models()->create(['name' => 'Negative', 'model_id' => 'negative', 'input_price' => '-2']);

        $component = Livewire::test(ModelsPage::class, ['slug' => $provider->slug])
            ->call('sortBy', 'input_price');

        $this->assertSame(
            ['cheap', 'expensive', 'negative', 'priceless'],
            $component->viewData('models')->pluck('model_id')->all(),
        );

        $component->call('sortBy', 'input_price');

        $this->assertSame(
            ['expensive', 'cheap', 'priceless', 'negative'],
            $component->viewData('models')->pluck('model_id')->all(),
        );
    }

    public function test_context_sort_keeps_zero_and_huge_contexts_last(): void
    {
        $provider = AiProvider::query()->create(['slug' => 'test-provider', 'name' => 'Test Provider']);
        $provider->models()->create(['name' => 'Large', 'model_id' => 'large', 'context_window' => 200000]);
        $provider->models()->create(['name' => 'Zero', 'model_id' => 'zero-context', 'context_window' => 0]);
        $provider->models()->create(['name' => 'Small', 'model_id' => 'small', 'context_window' => 128000]);
        $provider->models()->create(['name' => 'Huge', 'model_id' => 'huge-context', 'context_window' => 99_999_999]);
        $provider->models()->create(['name' => 'Missing', 'model_id' => 'missing-context']);

        $component = Livewire::test(ModelsPage::class, ['slug' => $provider->slug])
            ->call('sortBy', 'context_window');

        $modelIds = $component->viewData('models')->pluck('model_id')->all();

        $this->assertSame(['small', 'large'], array_slice($modelIds, 0, 2));
        $this->assertEqualsCanonicalizing(['zero-context', 'huge-context', 'missing-context'], array_slice($modelIds, 2));
    }

    public function test_selected_models_panel_marks_the_first_model_as_default_after_reordering(): void
    {
        $provider = AiProvider::query()->create(['slug' => 'test-provider', 'name' => 'Test Provider']);
        $first = $provider->models()->create(['name' => 'First Model', 'model_id' => 'first-model']);
        $second = $provider->models()->create(['name' => 'Second Model', 'model_id' => 'second-model']);

        Livewire::test(ModelsPage::class, ['slug' => $provider->slug])
            ->set('selected', [(string) $first->id, (string) $second->id])
            ->assertSee('Default')
            ->call('reorder', 1, 0)
            ->assertSee('Default');
    }

    public function test_model_search_matches_all_words_and_ranks_exact_names_or_ids_first(): void
    {
        $provider = AiProvider::query()->create(['slug' => 'test-provider', 'name' => 'Test Provider']);

        foreach ([
            ['A Gemini Flash Variant', 'google/gemini-flash-variant'],
            ['Gemini 3.7 Flash', 'google/gemini-3.7-flash'],
            ['Gemini Flash', 'google/gemini-flash'],
            ['Z Flash Alias', 'gemini-flash'],
            ['Gemini Pro', 'google/gemini-pro'],
        ] as [$name, $modelId]) {
            $provider->models()->create(['name' => $name, 'model_id' => $modelId]);
        }

        $component = Livewire::test(ModelsPage::class, ['slug' => $provider->slug]);

        foreach (['gemini flash', '  GEMINI--Flash  '] as $search) {
            $component->set('search', $search);

            $this->assertSame(
                ['Gemini Flash', 'Z Flash Alias', 'A Gemini Flash Variant', 'Gemini 3.7 Flash'],
                $component->viewData('models')->getCollection()->pluck('name')->all(),
            );
        }
    }

    public function test_select_all_toggles_the_visible_page_and_preserves_other_selections(): void
    {
        $provider = AiProvider::query()->create(['slug' => 'test-provider', 'name' => 'Test Provider']);
        $modelIds = [];

        foreach (range(1, 16) as $index) {
            $name = sprintf('Model %02d', $index);
            $modelIds[] = AiModel::query()->create([
                'provider_id' => $provider->id,
                'model_id' => strtolower(str_replace(' ', '-', $name)),
                'name' => $name,
            ])->id;
        }

        $firstPage = array_slice($modelIds, 0, 15);
        $secondPage = [(string) $modelIds[15]];

        Livewire::test(ModelsPage::class, ['slug' => $provider->slug])
            ->call('setPage', 2)
            ->set('selected', $secondPage)
            ->call('setPage', 1)
            ->call('togglePageSelection')
            ->assertSetStrict('selected', [...$secondPage, ...$firstPage])
            ->call('togglePageSelection')
            ->assertSetStrict('selected', $secondPage)
            ->set('search', 'model-01')
            ->call('togglePageSelection')
            ->assertSetStrict('selected', [...$secondPage, $modelIds[0]])
            ->set('search', 'no matching models')
            ->call('togglePageSelection')
            ->assertSetStrict('selected', [...$secondPage, $modelIds[0]]);
    }

    public function test_models_route_lists_all_providers_and_sorts_by_provider_name(): void
    {
        $zulu = AiProvider::query()->create(['slug' => 'zulu', 'name' => 'Zulu']);
        $alpha = AiProvider::query()->create(['slug' => 'alpha', 'name' => 'Alpha']);
        $zulu->models()->create(['name' => 'First Model', 'model_id' => 'first-model']);
        $alpha->models()->create(['name' => 'Second Model', 'model_id' => 'second-model']);

        $this->get(route('models'))
            ->assertOk()
            ->assertSeeInOrder(['First Model', 'Second Model'])
            ->assertSee(route('provider', ['slug' => $zulu->slug]))
            ->assertSee(route('provider', ['slug' => $alpha->slug]));

        $this->get(route('provider', ['slug' => $zulu->slug]))
            ->assertOk()
            ->assertSee('First Model')
            ->assertDontSee('Second Model');

        Livewire::test(ModelsPage::class)
            ->call('sortBy', 'provider')
            ->assertSeeInOrder(['Second Model', 'First Model'])
            ->call('sortBy', 'provider')
            ->assertSeeInOrder(['First Model', 'Second Model']);
    }

    public function test_models_filter_by_provider_without_changing_the_config_selection(): void
    {
        $alpha = AiProvider::query()->create(['slug' => 'alpha', 'name' => 'Alpha']);
        $beta = AiProvider::query()->create(['slug' => 'beta', 'name' => 'Beta']);
        $selected = $alpha->models()->create(['name' => 'Alpha Model', 'model_id' => 'alpha-model']);
        $beta->models()->create(['name' => 'Beta Match', 'model_id' => 'beta-match']);

        foreach (range(1, 15) as $index) {
            $alpha->models()->create(['name' => "Model $index", 'model_id' => "model-$index"]);
        }

        $this->get(route('models', ['provider' => 'beta']))
            ->assertOk()
            ->assertSee('Beta Match')
            ->assertDontSee('Alpha Model');

        $this->get(route('provider', ['slug' => 'alpha', 'provider' => 'beta']))
            ->assertOk()
            ->assertSee('Alpha Model')
            ->assertDontSee('All providers')
            ->assertDontSee('Beta Match');

        Livewire::test(ModelsPage::class)
            ->assertSee('All providers')
            ->assertSee('Alpha Model')
            ->assertSee('Beta Match')
            ->set('selected', [(string) $selected->id])
            ->call('setPage', 2)
            ->set('providerFilter', 'beta')
            ->assertSet('paginators.page', 1)
            ->assertSee('Beta Match')
            ->assertViewHas('models', fn ($models): bool => $models->total() === 1)
            ->call('togglePageSelection')
            ->assertSetStrict('selected', [(string) $selected->id])
            ->set('search', 'alpha')
            ->assertViewHas('models', fn ($models): bool => $models->total() === 0)
            ->set('providerFilter', '')
            ->assertViewHas('models', fn ($models): bool => $models->total() === 1);
    }

    public function test_models_selection_locks_to_one_provider_and_builds_its_config(): void
    {
        $alpha = AiProvider::query()->create(['slug' => 'alpha', 'name' => 'Alpha', 'api' => 'https://alpha.example']);
        $beta = AiProvider::query()->create(['slug' => 'beta', 'name' => 'Beta']);
        $first = $alpha->models()->create(['name' => 'First Model', 'model_id' => 'first-model']);
        $second = $alpha->models()->create(['name' => 'Second Model', 'model_id' => 'second-model']);
        $other = $beta->models()->create(['name' => 'Other Model', 'model_id' => 'other-model']);

        $component = Livewire::test(ModelsPage::class)
            ->call('togglePageSelection')
            ->assertSetStrict('selected', [])
            ->set('selected', [(string) $first->id])
            ->set('selected', [(string) $other->id, (string) $first->id])
            ->assertSetStrict('selected', [(string) $first->id])
            ->set('search', 'Other Model')
            ->call('togglePageSelection')
            ->assertSetStrict('selected', [(string) $first->id])
            ->set('search', '')
            ->call('togglePageSelection')
            ->assertSetStrict('selected', [(string) $first->id, $second->id])
            ->call('reorder', 1, 0)
            ->call('createAgentConfig');

        $config = AgentConfig::query()->sole();
        $this->assertSame('Alpha', $config->provider_name);
        $this->assertSame('https://alpha.example', $config->provider_api);
        $this->assertSame([$second->id, $first->id], $config->model_ids);
        $component->assertDispatched('load-codex-config', provider: $alpha->id, config: $config->id);

        $component->set('selected', [])
            ->set('selected', [(string) $other->id])
            ->assertSetStrict('selected', [(string) $other->id])
            ->call('removeSelected', $other->id)
            ->set('selected', [(string) $first->id])
            ->assertSetStrict('selected', [(string) $first->id]);
    }
}
