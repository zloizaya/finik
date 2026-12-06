<?php

declare(strict_types=1);

namespace App\Module\Deal\Api\Request;

use App\Module\Deal\Domain\Enum\DealStatus;
use DateTimeImmutable;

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
 * Нормализация входных данных Deal API.
 *
 * Планы и фронтенд используют camelCase, но 1C-импорт и ручные вызовы
 * присылают snake_case. Приводим ключи к camelCase до валидации, чтобы
 * `pipeline_id` и `pipelineId` работали одинаково.
 */
final class DealInput
{
    /** «Свежие» сделки: обновлены за последние N дней. */
    public const FRESH_DAYS = 30;

    private const FILTER_KEYS = [
        'pipelineId',
        'stageId',
        'typeId',
        'tagId',
        'responsibleId',
        'counterpartyId',
    ];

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

            // Ключи customFields — стабильные коды полей (`lead_source`),
            // их нельзя приводить к camelCase.
            if ($normalizedKey === 'customFields' && is_array($value)) {
                $result[$normalizedKey] = $value;
                continue;
            }

            $result[$normalizedKey] = is_array($value) ? self::normalize($value) : $value;
        }

        return $result;
    }

    /**
     * Оставляет только перечисленные ключи (для patch-семантики).
     *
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

    /**
     * Фильтры списка/экспорта сделок.
     *
     * @param array<array-key, mixed> $query
     *
     * @return array{
     *     pipelineId?: int,
     *     stageId?: int,
     *     typeId?: int,
     *     tagId?: int,
     *     responsibleId?: int,
     *     counterpartyId?: int,
     *     status?: DealStatus,
     *     search?: string
     * }
     */
    public static function listFilters(array $query): array
    {
        $filters = [];

        foreach (self::FILTER_KEYS as $key) {
            if (isset($query[$key]) && $query[$key] !== '') {
                $filters[$key] = (int) $query[$key];
            }
        }

        if (isset($query['status']) && is_string($query['status']) && $query['status'] !== '') {
            $status = DealStatus::tryFrom($query['status']);
            if ($status !== null) {
                $filters['status'] = $status;
            }
        }

        if (isset($query['search']) && is_scalar($query['search'])) {
            $search = trim((string) $query['search']);
            if ($search !== '') {
                $filters['search'] = $search;
            }
        }

        return $filters;
    }

    /**
     * Нижняя граница `updated_at` для фильтра свежести.
     *
     * Явный `updatedFrom` (Y-m-d) имеет приоритет; иначе `fresh=1`
     * отсекает сделки, не обновлявшиеся FRESH_DAYS дней.
     *
     * @param array<array-key, mixed> $query
     */
    public static function updatedFrom(array $query): ?DateTimeImmutable
    {
        if (isset($query['updatedFrom']) && $query['updatedFrom'] !== '') {
            return new DateTimeImmutable((string) $query['updatedFrom']);
        }

        return self::bool($query['fresh'] ?? null)
            ? new DateTimeImmutable('-' . self::FRESH_DAYS . ' days')
            : null;
    }

    /**
     * Парсит булево значение из JSON/multipart/query.
     */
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

        // Уже camelCase-ключи с подчёркиванием внутри значения не трогаем.
        if (str_starts_with($key, '_')) {
            return $key;
        }

        return lcfirst(str_replace(' ', '', ucwords(str_replace('_', ' ', strtolower($key)))));
    }
}
