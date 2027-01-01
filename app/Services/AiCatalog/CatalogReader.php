<?php

namespace App\Services\AiCatalog;

use RuntimeException;

class CatalogReader
{
    /**
     * Read and validate a catalog file.
     *
     * Returns null when the file does not exist so callers can skip the
     * source and warn. Throws when the file exists but is malformed.
     *
     * @return array<string, mixed>|null
     */
    public function read(string $path): ?array
    {
        if (! is_file($path)) {
            return null;
        }

        $source = basename($path) === 'openrouter.json' ? 'openrouter' : 'models-dev';
        $data = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);

        if (! $this->isValid($data, $source)) {
            throw new RuntimeException("Unexpected catalog structure in [{$path}].");
        }

        /** @var array<string, mixed> $data */
        return $data;
    }

    public function isValid(mixed $data, string $source): bool
    {
        if ($source === 'openrouter') {
            return is_array($data['data'] ?? null)
                && array_is_list($data['data'])
                && collect($data['data'])->every(fn (mixed $model): bool => is_array($model) && is_string($model['id'] ?? null) && $model['id'] !== '');
        }

        return is_array($data)
            && $data !== []
            && ! array_is_list($data)
            && collect($data)->every(fn (mixed $provider): bool => is_array($provider) && is_array($provider['models'] ?? null));
    }
}
