<?php

namespace Tests\Feature;

use App\Livewire\ModelsPage;
use App\Livewire\Provider\ConfigBuilder;
use App\Models\AiProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class LegalPagesAndCatalogDisplayTest extends TestCase
{
    use RefreshDatabase;

    public function test_terms_page_renders_the_markdown_file(): void
    {
        $this->get('/terms')
            ->assertOk()
            ->assertSee('Terms of Service')
            ->assertSee('Last updated: January 2, 2027')
            ->assertSee('The service is provided', false);
    }

    public function test_privacy_page_renders_the_markdown_file(): void
    {
        $this->get('/privacy')
            ->assertOk()
            ->assertSee('Privacy Policy')
            ->assertSee('does not sell personal data');
    }

    public function test_footer_links_to_terms_and_privacy_pages(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee(route('terms'))
            ->assertSee(route('privacy'))
            ->assertDontSee('href="#"');
    }

    public function test_models_search_without_results_shows_a_notice_and_singular_count(): void
    {
        $provider = AiProvider::query()->create(['slug' => 'alpha', 'name' => 'Alpha']);
        $provider->models()->create(['name' => 'Only Model', 'model_id' => 'only-model']);

        Livewire::test(ModelsPage::class, ['slug' => $provider->slug])
            ->assertSee('1 model')
            ->assertDontSee('1 models')
            ->set('search', 'no-such-model')
            ->assertSee('No models found')
            ->assertSee('No models match')
            ->call('clearFilters')
            ->assertSet('search', '')
            ->assertSee('Only Model');
    }

    public function test_model_table_shows_cached_price_popovers(): void
    {
        $provider = AiProvider::query()->create(['slug' => 'alpha', 'name' => 'Alpha']);
        $provider->models()->create([
            'name' => 'Rich Model',
            'model_id' => 'rich-model',
            'family' => 'Rich Family',
            'max_output_tokens' => 8192,
            'cache_read_price' => '0.1',
            'cache_write_price' => '0.2',
            'supports_reasoning' => true,
            'supports_tools' => true,
            'release_date' => '2026-01-15',
            'input_modalities' => ['text', 'image'],
            'output_modalities' => ['text'],
        ]);

        $this->get(route('provider', ['slug' => $provider->slug]))
            ->assertOk()
            ->assertSee('Cache read')
            ->assertSee('Cache write')
            ->assertSee('Cache read: $0.1')
            ->assertSee('Cache write: $0.2')
            ->assertSee('Show cached prices for Rich Model')
            ->assertDontSee('Max output')
            ->assertDontSee('Capabilities')
            ->assertDontSee('Released')
            ->assertSee('$/M tokens for text models. Audio/image/video models show their native unit (/minute, /second, etc.).')
            ->assertDontSee('Input price')
            ->assertDontSee('Output price')
            ->assertSee('aria-label="image"', false)
            ->assertDontSee('text, image -> text')
            ->assertSee('Rich Family')
            ->assertDontSee('8,192')
            ->assertDontSee('Reasoning')
            ->assertDontSee('Tools')
            ->assertDontSee('2026-01-15');
    }

    public function test_config_builder_modal_uses_linux_macos_tab_and_api_key_privacy_note(): void
    {
        Livewire::test(ConfigBuilder::class)
            ->set('built', true)
            ->assertSee('Linux/macOS')
            ->assertDontSee('>Linux</button>', false)
            ->set('probeTest', true)
            ->assertSee('never sent to or stored by CodexPicker');
    }

    public function test_providers_page_uses_api_label_and_no_results_notice(): void
    {
        $provider = AiProvider::query()->create(['slug' => 'alpha', 'name' => 'Alpha']);
        $provider->models()->create(['name' => 'Only Model', 'model_id' => 'only-model']);

        $this->get(route('providers'))
            ->assertOk()
            ->assertSee('API')
            ->assertDontSee('>Api<', false);

        Livewire::test(\App\Livewire\ProvidersPage::class)
            ->set('search', 'no-such-provider')
            ->assertSee('No providers found')
            ->call('clearFilters')
            ->assertSee('Alpha');
    }
}
