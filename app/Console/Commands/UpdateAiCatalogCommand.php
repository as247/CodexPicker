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
    protected $signature = 'ai:update';

    protected $description = 'Download and import changed AI catalog datasets';

    private const SOURCES = [
        'all' => 'https://models.dev/api.json?type=all',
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

            $status = self::SUCCESS;
            foreach (self::SOURCES as $source => $url) {
                try {
                    $this->updateSource($disk, $source, $url);
                } catch (Throwable $exception) {
                    $this->error("Could not update {$source}.json: ".$exception->getMessage());
                    $status = self::FAILURE;
                }
            }

            return $status;
        } finally {
            fclose($lock);
        }
    }

    private function updateSource(FilesystemAdapter $disk, string $source, string $url): void
    {
        $filename = "{$source}.json";
        $path = "ai/{$filename}";
        $contents = $this->download($source, $url);

        if ($disk->get($path) === $contents) {
            $this->info("{$filename} is unchanged.");

            return;
        }

        $stagingDirectory = 'ai/.update';
        $stagedPath = "{$stagingDirectory}/{$filename}";

        try {
            if (! $disk->put($stagedPath, $contents)) {
                throw new RuntimeException("Could not write [{$stagedPath}].");
            }

            DB::transaction(function () use ($disk, $source, $stagingDirectory): void {
                $status = $this->call('ai:import', [
                    '--source' => $source,
                    '--path' => $disk->path($stagingDirectory),
                ]);

                if ($status !== self::SUCCESS) {
                    throw new RuntimeException('Import failed.');
                }
            });

            if (! $disk->move($stagedPath, $path)) {
                throw new RuntimeException("Could not replace [{$path}].");
            }

            $this->info("Updated {$path}.");
        } finally {
            $disk->delete($stagedPath);
        }
    }

    private function download(string $source, string $url): string
    {
        try {
            $response = Http::acceptJson()->connectTimeout(5)->timeout(30)->get($url)->throw();
            $contents = $response->body();
            $data = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);

            $valid = $source === 'openrouter'
                ? is_array($data['data'] ?? null) && array_is_list($data['data'])
                : is_array($data) && $data !== [] && ! array_is_list($data)
                    && array_all($data, fn ($provider): bool => is_array($provider['models'] ?? null));

            if ($response->successful() && $valid) {
                return $contents;
            }

            throw new RuntimeException('Unexpected catalog response.');
        } catch (HttpClientException|JsonException|RuntimeException $exception) {
            $this->warn("Using resources/json/{$source}.json: ".$exception->getMessage());

            return File::get(resource_path("json/{$source}.json"));
        }
    }
}
