<?php

declare(strict_types=1);

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as published
 * by the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

namespace App\Module\Vat\Domain\ValueObject;

/**
 * Нормализованные правила ретро-разбора НДС (настройка `vat.retro_rules`).
 *
 * Источники правил ищутся в порядке `priority`; первый совпавший выигрывает.
 * Некорректные записи конфигурации молча отбрасываются — повреждённый
 * оверрайд не должен ронять анализ.
 */
final readonly class VatRetroRules
{
    public const SOURCE_COUNTERPARTY = 'counterparty';
    public const SOURCE_CATEGORY = 'category';
    public const SOURCE_DESCRIPTION = 'description';
    public const SOURCE_AMOUNT = 'amount';

    public const SOURCES = [
        self::SOURCE_COUNTERPARTY,
        self::SOURCE_CATEGORY,
        self::SOURCE_DESCRIPTION,
        self::SOURCE_AMOUNT,
    ];

    /**
     * @param list<string>                                                           $priority
     * @param list<array{counterpartyId: int|null, inn: string|null, rate: int, included: bool}> $counterpartyRules
     * @param list<array{categoryId: int, rate: int, included: bool}>                $categoryRules
     * @param list<array{pattern: string, rate: int, included: bool}>                $descriptionRules
     * @param list<int>                                                               $amountRates
     */
    private function __construct(
        public array $priority,
        public array $counterpartyRules,
        public array $categoryRules,
        public array $descriptionRules,
        public array $amountRates,
    ) {
    }

    /**
     * @param array<string, mixed> $config
     */
    public static function fromArray(array $config): self
    {
        return new self(
            self::parsePriority($config['priority'] ?? null),
            self::parseCounterpartyRules($config['counterpartyRules'] ?? null),
            self::parseCategoryRules($config['categoryRules'] ?? null),
            self::parseDescriptionRules($config['descriptionRules'] ?? null),
            self::parseAmountRates($config['amountRates'] ?? null),
        );
    }

    /**
     * @return list<string>
     */
    private static function parsePriority(mixed $value): array
    {
        if (!is_array($value)) {
            return self::SOURCES;
        }

        $priority = [];

        foreach ($value as $source) {
            if (is_string($source) && in_array($source, self::SOURCES, true) && !in_array($source, $priority, true)) {
                $priority[] = $source;
            }
        }

        return $priority === [] ? self::SOURCES : $priority;
    }

    /**
     * @return list<array{counterpartyId: int|null, inn: string|null, rate: int, included: bool}>
     */
    private static function parseCounterpartyRules(mixed $value): array
    {
        if (!is_array($value)) {
            return [];
        }

        $rules = [];

        foreach ($value as $entry) {
            if (!is_array($entry)) {
                continue;
            }

            $rate = self::parseRate($entry['rate'] ?? null);
            if ($rate === null) {
                continue;
            }

            $id = $entry['counterpartyId'] ?? null;
            $counterpartyId = is_int($id) && $id > 0 ? $id : null;

            $innRaw = $entry['inn'] ?? null;
            $inn = is_string($innRaw) && trim($innRaw) !== '' ? trim($innRaw) : null;

            if ($counterpartyId === null && $inn === null) {
                continue;
            }

            $rules[] = [
                'counterpartyId' => $counterpartyId,
                'inn' => $inn,
                'rate' => $rate,
                'included' => self::parseIncluded($entry['included'] ?? null),
            ];
        }

        return $rules;
    }

    /**
     * @return list<array{categoryId: int, rate: int, included: bool}>
     */
    private static function parseCategoryRules(mixed $value): array
    {
        if (!is_array($value)) {
            return [];
        }

        $rules = [];

        foreach ($value as $entry) {
            if (!is_array($entry)) {
                continue;
            }

            $categoryId = $entry['categoryId'] ?? null;
            $rate = self::parseRate($entry['rate'] ?? null);

            if (!is_int($categoryId) || $categoryId <= 0 || $rate === null) {
                continue;
            }

            $rules[] = [
                'categoryId' => $categoryId,
                'rate' => $rate,
                'included' => self::parseIncluded($entry['included'] ?? null),
            ];
        }

        return $rules;
    }

    /**
     * @return list<array{pattern: string, rate: int, included: bool}>
     */
    private static function parseDescriptionRules(mixed $value): array
    {
        if (!is_array($value)) {
            return [];
        }

        $rules = [];

        foreach ($value as $entry) {
            if (!is_array($entry)) {
                continue;
            }

            $pattern = $entry['pattern'] ?? null;
            $rate = self::parseRate($entry['rate'] ?? null);

            if (!is_string($pattern) || $pattern === '' || $rate === null) {
                continue;
            }

            // Невалидный регексп отбрасываем: @preg_match молча вернёт false.
            if (@preg_match('~' . str_replace('~', '\~', $pattern) . '~ui', '') === false) {
                continue;
            }

            $rules[] = [
                'pattern' => $pattern,
                'rate' => $rate,
                'included' => self::parseIncluded($entry['included'] ?? null),
            ];
        }

        return $rules;
    }

    /**
     * @return list<int>
     */
    private static function parseAmountRates(mixed $value): array
    {
        if (!is_array($value)) {
            return [20, 18, 10, 22, 5];
        }

        $rates = [];

        foreach ($value as $rate) {
            $parsed = self::parseRate($rate);

            if ($parsed !== null && !in_array($parsed, $rates, true)) {
                $rates[] = $parsed;
            }
        }

        return $rates === [] ? [20, 18, 10, 22, 5] : $rates;
    }

    private static function parseRate(mixed $value): ?int
    {
        if (!is_int($value) || $value < 0 || $value > 100) {
            return null;
        }

        return $value;
    }

    private static function parseIncluded(mixed $value): bool
    {
        return is_bool($value) ? $value : true;
    }
}
