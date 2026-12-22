<?php

namespace Tests\Feature;

use App\Models\AiModel;
use App\Models\AiProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ProviderModelSelectionTest extends TestCase
{
    use RefreshDatabase;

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

        $component = Livewire::test('pages::provider', ['slug' => $provider->slug]);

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

        Livewire::test('pages::provider', ['slug' => $provider->slug])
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
}
