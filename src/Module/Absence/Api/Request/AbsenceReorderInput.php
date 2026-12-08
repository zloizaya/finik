<?php

declare(strict_types=1);

namespace App\Module\Absence\Api\Request;

use InvalidArgumentException;

use function array_is_list;
use function array_key_exists;
use function ctype_digit;
use function is_array;
use function is_int;
use function is_string;
use function sprintf;

/**
 * Нормализация payload перестановки типов отсутствий.
 *
 * Поддерживаются формы:
 * - `[3, 1, 2]` — порядок id;
 * - `[{"id": 3, "sortOrder": 10}, …]`;
 * - `{"ids": [3, 1, 2]}`;
 * - `{"items": [{"id": 3, "sortOrder": 10}, …]}`.
 */
final class AbsenceReorderInput
{
    /**
     * @param array<array-key, mixed> $body
     * @return list<array{id: int, sortOrder?: int}>
     */
    public static function normalize(array $body): array
    {
        $items = $body;
        if (array_key_exists('items', $body) && is_array($body['items'])) {
            $items = $body['items'];
        } elseif (array_key_exists('ids', $body) && is_array($body['ids'])) {
            $items = $body['ids'];
        } elseif (!array_is_list($body) && array_key_exists('id', $body)) {
            $items = [$body];
        }

        if ($items === []) {
            throw new InvalidArgumentException('Reorder payload must be a non-empty array.');
        }

        $result = [];
        foreach ($items as $item) {
            if (is_int($item) || (is_string($item) && ctype_digit($item))) {
                $result[] = ['id' => self::intValue($item, 1)];
                continue;
            }

            if (!is_array($item) || !array_key_exists('id', $item)) {
                throw new InvalidArgumentException('Each reorder item must be an id or an object with id.');
            }

            $normalized = ['id' => self::intValue($item['id'], 1)];
            if (array_key_exists('sortOrder', $item) && $item['sortOrder'] !== null) {
                $normalized['sortOrder'] = self::intValue($item['sortOrder'], 0);
            }
            $result[] = $normalized;
        }

        return $result;
    }

    private static function intValue(mixed $value, int $minimum): int
    {
        if (is_int($value)) {
            $result = $value;
        } elseif (is_string($value) && ctype_digit($value)) {
            $result = (int) $value;
        } else {
            throw new InvalidArgumentException('Reorder value must be an integer.');
        }

        if ($result < $minimum) {
            throw new InvalidArgumentException(sprintf(
                'Reorder value must be at least %d, %d given.',
                $minimum,
                $result,
            ));
        }

        return $result;
    }
}
