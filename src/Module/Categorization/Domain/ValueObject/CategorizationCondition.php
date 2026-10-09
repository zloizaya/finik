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

namespace App\Module\Categorization\Domain\ValueObject;

use App\Module\Categorization\Domain\Enum\CategorizationField;
use App\Module\Categorization\Domain\Enum\CategorizationOperator;
use App\Module\Categorization\Domain\Exception\CategorizationInvalidConditionException;
use App\Shared\Domain\Json\JsonCodec;

use function is_string;
use function mb_stripos;
use function mb_strlen;
use function preg_match;
use function preg_replace;
use function trim;

/**
 * Условие правила категоризации: `{field, operator, value}`.
 *
 * Хранится в БД JSON-строкой (`categorization_rules.condition`), в API
 * отдаётся объектом. Сравнение регистронезависимое и работает по UTF-8.
 */
final readonly class CategorizationCondition
{
    private const MAX_VALUE_LENGTH = 255;

    public function __construct(
        private CategorizationField $field,
        private CategorizationOperator $operator,
        private string $value,
    ) {
    }

    /**
     * @param array<array-key, mixed> $condition
     * @throws CategorizationInvalidConditionException
     */
    public static function fromArray(array $condition): self
    {
        $fieldValue = $condition['field'] ?? null;
        $operatorValue = $condition['operator'] ?? null;
        $value = $condition['value'] ?? null;

        if (!is_string($fieldValue) || !is_string($operatorValue) || !is_string($value)) {
            throw CategorizationInvalidConditionException::forShape();
        }

        $field = CategorizationField::tryFrom($fieldValue);
        if ($field === null) {
            throw CategorizationInvalidConditionException::forField($fieldValue);
        }

        $operator = CategorizationOperator::tryFrom($operatorValue);
        if ($operator === null) {
            throw CategorizationInvalidConditionException::forOperator($operatorValue);
        }

        $value = trim($value);
        if ($value === '') {
            throw CategorizationInvalidConditionException::forEmptyValue();
        }

        if (mb_strlen($value) > self::MAX_VALUE_LENGTH) {
            throw CategorizationInvalidConditionException::forTooLongValue(self::MAX_VALUE_LENGTH);
        }

        if ($operator === CategorizationOperator::REGEX && !self::isValidRegex($value)) {
            throw CategorizationInvalidConditionException::forInvalidRegex($value);
        }

        return new self($field, $operator, $value);
    }

    /**
     * @throws CategorizationInvalidConditionException
     */
    public static function fromJson(string $json): self
    {
        try {
            $decoded = JsonCodec::decode($json);
        } catch (\JsonException) {
            throw CategorizationInvalidConditionException::forShape();
        }

        return self::fromArray($decoded);
    }

    /**
     * @return array{field: string, operator: string, value: string}
     */
    public function toArray(): array
    {
        return [
            'field' => $this->field->value,
            'operator' => $this->operator->value,
            'value' => $this->value,
        ];
    }

    public function toJson(): string
    {
        return JsonCodec::encode($this->toArray());
    }

    public function getField(): CategorizationField
    {
        return $this->field;
    }

    public function getOperator(): CategorizationOperator
    {
        return $this->operator;
    }

    public function getValue(): string
    {
        return $this->value;
    }

    /**
     * Пустое значение поля не совпадает ни с одним условием (кроме `equals`
     * с пустым шаблоном, который запрещён валидацией).
     */
    public function matches(?string $subject): bool
    {
        if ($subject === null || $subject === '') {
            return false;
        }

        return match ($this->operator) {
            CategorizationOperator::CONTAINS => mb_stripos($subject, $this->value) !== false,
            CategorizationOperator::EQUALS => mb_stripos($subject, $this->value) === 0
                && mb_strlen($subject) === mb_strlen($this->value),
            CategorizationOperator::STARTS_WITH => mb_stripos($subject, $this->value) === 0,
            CategorizationOperator::REGEX => preg_match(self::delimit($this->value), $subject) === 1,
        };
    }

    private static function isValidRegex(string $pattern): bool
    {
        return @preg_match(self::delimit($pattern), '') !== false;
    }

    /**
     * Оборачивает шаблон в разделители: слэши внутри выражения экранируются,
     * сравнение регистронезависимое и по UTF-8.
     *
     * @return non-empty-string
     */
    private static function delimit(string $pattern): string
    {
        $escaped = preg_replace('/(?<!\\\\)\//', '\\/', $pattern) ?? $pattern;

        return '/' . $escaped . '/iu';
    }
}
