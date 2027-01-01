<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\Client\HttpClientException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use JsonException;
use RuntimeException;
use Throwable;

class UpdateAiCatalogCommand extends Command
{
    protected $signature = 'ai:update
        {--force : Reimport when both sources are available, even if the cached datasets are unchanged}';

    protected $description = 'Download and import changed AI catalog datasets';

    private const SOURCES = [
        'models-dev' => 'https://models.dev/api.json?type=all',
        'openrouter' => 'https://openrouter.ai/api/v1/models',
    ];

    public function handle(): int
    {
        $disk = Storage::disk('local');
        File::ensureDirectoryExists($disk->path('ai'));

        $lock = fopen($disk->path('ai/.update.lock'), 'c');
        if ($lock === false) {
            $this->error('Could not open the AI catalog update lock.');

            return self::FAILURE;
        }

        try {
            if (! flock($lock, LOCK_EX | LOCK_NB)) {
                $this->error('Could not acquire the AI catalog update lock.');

                return self::FAILURE;
            }

            $this->updateCatalog($disk);

            return self::SUCCESS;
        } catch (Throwable $exception) {
            $this->error('Could not update the AI catalog: '.$exception->getMessage());

            return self::FAILURE;
        } finally {
            fclose($lock);
        }
    }

    private function updateCatalog(FilesystemAdapter $disk): void
    {
        $datasets = [];
        $changed = [];
        $complete = true;

        foreach (self::SOURCES as $source => $url) {
            $cached = $disk->get("ai/{$source}.json");
            $contents = $this->download($source, $url);
            $complete = $complete && $contents !== null;
            $dataset = $contents ?? $cached;

            if ($dataset === null) {
                $this->warn("Skipping {$source}: download failed and no cached catalog exists yet.");

                continue;
            }

            $datasets[$source] = $dataset;

            if ($dataset !== $cached) {
                $changed[] = $source;
            }
        }

        if ($datasets === []) {
            throw new RuntimeException('No AI catalog could be downloaded or loaded from cache. Check the source endpoints and try again.');
        }

        if ($changed === [] && (! $complete || ! $this->option('force'))) {
            $this->info('AI catalog datasets are unchanged.');

            return;
        }

        $stagingDirectory = 'ai/.update';

        try {
            foreach ($datasets as $source => $contents) {
                $path = "{$stagingDirectory}/{$source}.json";
                if (! $disk->put($path, $contents)) {
                    throw new RuntimeException("Could not write [{$path}].");
                }
            }

            $sources = $complete ? ['both'] : $changed;
            DB::transaction(function () use ($disk, $sources, $stagingDirectory): void {
                foreach ($sources as $source) {
                    $status = $this->call('ai:import', [
                        '--source' => $source,
                        '--path' => $disk->path($stagingDirectory),
                    ]);

                    if ($status !== self::SUCCESS) {
                        throw new RuntimeException('Import failed.');
                    }
                }
            });

            // Keep the previous snapshot until both live sources can be reconciled.
            if ($complete) {
                foreach ($changed as $source) {
                    $path = "ai/{$source}.json";
                    if (! $disk->move("{$stagingDirectory}/{$source}.json", $path)) {
                        throw new RuntimeException("Could not replace [{$path}].");
                    }

                    $this->info("Updated {$path}.");
                }
            }
        } finally {
            foreach (array_keys($datasets) as $source) {
                $disk->delete("{$stagingDirectory}/{$source}.json");
            }
        }
    }

    private function download(string $source, string $url): ?string
    {
        try {
            $response = Http::acceptJson()->connectTimeout(5)->timeout(30)->get($url)->throw();
            $contents = $response->body();
            $data = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);

            $valid = $source === 'openrouter'
                ? is_array($data['data'] ?? null) && array_is_list($data['data'])
                : is_array($data) && $data !== [] && ! array_is_list($data)
                    && collect($data)->every(fn ($provider): bool => is_array($provider['models'] ?? null));

            if ($response->successful() && $valid) {
                return $contents;
            }

            throw new RuntimeException('Unexpected catalog response.');
        } catch (HttpClientException|JsonException|RuntimeException $exception) {
            $this->warn("Download failed for {$source}.json: ".$exception->getMessage());

            return null;
        }
    }
}
