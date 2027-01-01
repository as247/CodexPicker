<?php

namespace App\Support;

class ModelFormatter
{
    public static function formatCost(string|float|null $cost): string
    {
        if ($cost === null || $cost < 0) {
            return '—';
        }

        $formatted = rtrim(rtrim(number_format((float) $cost, 8, '.', ''), '0'), '.');

        return '$'.($formatted === '' || $formatted === '-0' ? '0' : $formatted);
    }

    public static function formatModalities(mixed $input, mixed $output): string
    {
        if (! is_array($input) && ! is_array($output)) {
            return '—';
        }

        $input = is_array($input) ? $input : [];
        $output = is_array($output) ? $output : [];

        return implode(', ', $input).' -> '.implode(', ', $output);
    }

    /** @return list<string> */
    public static function capabilities(bool $reasoning, bool $tools, bool $structuredOutput, bool $temperature, bool $openWeights): array
    {
        $capabilities = [];

        if ($reasoning) {
            $capabilities[] = 'Reasoning';
        }

        if ($tools) {
            $capabilities[] = 'Tools';
        }

        if ($structuredOutput) {
            $capabilities[] = 'Structured output';
        }

        if ($temperature) {
            $capabilities[] = 'Temperature';
        }

        if ($openWeights) {
            $capabilities[] = 'Open weights';
        }

        return $capabilities;
    }
}
