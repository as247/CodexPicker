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
}
