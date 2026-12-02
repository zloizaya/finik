<?php

declare(strict_types=1);

namespace App\Shared\CustomField\Api\Request;

use function array_key_exists;
use function filter_var;
use function is_array;
use function is_bool;
use function is_scalar;
use function is_string;
use function lcfirst;
use function str_contains;
use function str_replace;
use function str_starts_with;
use function strtolower;
use function trim;
use function ucwords;

/**
 * Нормализация входных данных API пользовательских полей.
 */
final class CustomFieldInput
{
    /**
     * @param array<array-key, mixed> $input
     *
     * @return array<array-key, mixed>
     */
    public static function normalize(array $input): array
    {
        $result = [];

        foreach ($input as $key => $value) {
            $normalizedKey = is_string($key) ? self::camelize($key) : $key;

            // Ключи customFields — стабильные коды полей, их нельзя camelCase-ить.
            if ($normalizedKey === 'customFields' && is_array($value)) {
                $result[$normalizedKey] = $value;
                continue;
            }

            $result[$normalizedKey] = is_array($value) ? self::normalize($value) : $value;
        }

        return $result;
    }

    /**
     * @param array<array-key, mixed> $input
     * @param list<string> $keys
     *
     * @return array<string, mixed>
     */
    public static function only(array $input, array $keys): array
    {
        $result = [];

        foreach ($keys as $key) {
            if (array_key_exists($key, $input)) {
                $result[$key] = $input[$key];
            }
        }

        return $result;
    }

    public static function bool(mixed $value, bool $default = false): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if ($value === null) {
            return $default;
        }

        if (is_scalar($value)) {
            $parsed = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

            return $parsed ?? $default;
        }

        return $default;
    }

    private static function camelize(string $key): string
    {
        if (!str_contains($key, '_')) {
            return $key;
        }

        if (str_starts_with($key, '_')) {
            return $key;
        }

        return lcfirst(str_replace(' ', '', ucwords(str_replace('_', ' ', strtolower($key)))));
    }
}
