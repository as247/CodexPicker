<?php

namespace App\Console\Commands;

use App\Models\AiModel;
use App\Models\AiProvider;
use App\Services\AiCatalog\CatalogReader;
use App\Services\AiCatalog\MissingModelPruner;
use App\Services\AiCatalog\ModelsDevImporter;
use App\Services\AiCatalog\OpenRouterImporter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ImportAiCatalogCommand extends Command
{
    protected $signature = 'ai:import
        {--source=both : models-dev, openrouter or both}
        {--path= : Base directory containing models-dev.json and openrouter.json}';

    protected $description = 'Import AI catalog datasets and remove missing models when both datasets are available';

    public function handle(): int
    {
        $source = (string) $this->option('source');

        if (! in_array($source, ['models-dev', 'openrouter', 'both'], true)) {
            $this->error("Unknown source [{$source}]. Use models-dev, openrouter or both.");

            return self::FAILURE;
        }

        $basePath = (string) ($this->option('path') ?: Storage::disk('local')->path('ai'));

        $modelsDev = $source !== 'openrouter' ? $this->readCatalog($basePath.'/models-dev.json') : null;
        $openRouter = $source !== 'models-dev' ? $this->readCatalog($basePath.'/openrouter.json') : null;

        DB::transaction(function () use ($modelsDev, $openRouter): void {
            $complete = $modelsDev !== null && $openRouter !== null;
            $existingIds = $complete ? array_values(array_map('intval', AiModel::query()->pluck('id')->all())) : [];
            $seenIds = $complete ? [] : null;

            if ($modelsDev !== null) {
                $summaries = app(ModelsDevImporter::class)->import($modelsDev, $seenIds);

                foreach ($summaries as $summary) {
                    $this->line(sprintf('  %s: %d models', $summary['slug'], $summary['count']));
                }
            }

            if ($openRouter !== null) {
                $summary = app(OpenRouterImporter::class)->import($openRouter['data'], $seenIds);

                $this->line("  openrouter: {$summary['created']} created, {$summary['merged']} merged with models-dev.json entries.");
            }

            if ($seenIds !== null) {
                $deleted = app(MissingModelPruner::class)->prune($existingIds, $seenIds);

                $this->info("Removed {$deleted} models missing from both catalogs.");
            }
        });

        $this->info('Done. Providers: '.AiProvider::query()->count().', models: '.AiModel::query()->count().'.');

        return self::SUCCESS;
    }

    /** @return array<string, mixed>|null */
    private function readCatalog(string $path): ?array
    {
        $data = app(CatalogReader::class)->read($path);

        if ($data === null) {
            $this->warn('Skipping '.basename($path).": file [{$path}] not found.");

            return null;
        }

        $this->info("Importing providers and models from [{$path}]...");

        return $data;
    }
}
