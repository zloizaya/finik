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

namespace App\Module\CrmAutomation\Application\Condition;

use App\Module\CrmAutomation\Domain\Condition\ConditionContext;
use App\Module\CrmAutomation\Domain\Condition\ConditionEngineInterface;
use App\Module\CrmAutomation\Domain\Condition\ConditionOperator;
use App\Module\CrmAutomation\Domain\Condition\ConditionValidationError;
use App\Module\CrmAutomation\Domain\Condition\EntityFieldCatalog;
use App\Module\CrmAutomation\Domain\Condition\FieldDefinition;
use App\Module\CrmAutomation\Domain\Enum\CrmAutomationEntity;

use function array_is_list;
use function array_key_exists;
use function count;
use function explode;
use function implode;
use function in_array;
use function is_array;
use function is_bool;
use function is_int;
use function is_numeric;
use function is_scalar;
use function is_string;
use function mb_stripos;
use function mb_strtolower;
use function mb_substr;
use function sprintf;
use function str_contains;
use function str_ends_with;
use function str_starts_with;
use function strtotime;
use function trim;

/**
 * Парсер, валидатор и вычислитель условий.
 *
 * Поддерживает два равнозначных формата:
 * - массив листьев/групп (AND по умолчанию): `[{field, operator, value}, ...]`;
 * - группу: `{logic: and|or, conditions: [...]}`.
 *
 * Вложенность групп ограничена пятью уровнями. Суммы сравниваются как целые
 * копейки, даты — как моменты времени, строки — без учёта регистра для
 * contains/starts_with/ends_with.
 */
final readonly class ConditionEngine implements ConditionEngineInterface
{
    public const MAX_DEPTH = 5;

    private const GROUP_KEYS = ['logic', 'conditions', 'items'];

    private CrmAutomationFieldCatalog $fields;

    public function __construct(?CrmAutomationFieldCatalog $fields = null)
    {
        $this->fields = $fields ?? new CrmAutomationFieldCatalog();
    }

    /**
     * @return list<ConditionValidationError>
     */
    public function validate(CrmAutomationEntity $entity, array $conditions): array
    {
        $conditions = $this->normalize($conditions);
        if ($conditions === []) {
            return [];
        }

        $errors = [];
        if (array_is_list($conditions)) {
            foreach ($conditions as $index => $node) {
                $this->validateNode($entity, $node, 'conditions.' . $index, 1, $errors);
            }

            return $errors;
        }

        $this->validateNode($entity, $conditions, 'conditions', 1, $errors);

        return $errors;
    }

    public function evaluate(array $conditions, ConditionContext $context): bool
    {
        $conditions = $this->normalize($conditions);
        if ($conditions === []) {
            return true;
        }

        if ($this->isGroup($conditions)) {
            return $this->evaluateGroup($conditions, $context);
        }

        if (!array_is_list($conditions)) {
            return $this->evaluateLeaf($conditions, $context);
        }

        foreach ($conditions as $node) {
            if (!is_array($node)) {
                return false;
            }
            if ($this->isGroup($node)) {
                if (!$this->evaluateGroup($node, $context)) {
                    return false;
                }

                continue;
            }

            if (!$this->evaluateLeaf($node, $context)) {
                return false;
            }
        }

        return true;
    }

    public function matchedPaths(array $conditions, ConditionContext $context): array
    {
        $conditions = $this->normalize($conditions);
        $paths = [];
        $this->collectMatchedPaths($conditions, 'conditions', $context, $paths);

        return $paths;
    }

    /**
     * @param list<ConditionValidationError> $errors
     */
    private function validateNode(
        CrmAutomationEntity $entity,
        mixed $node,
        string $path,
        int $depth,
        array &$errors,
    ): void {
        if (!is_array($node)) {
            $errors[] = new ConditionValidationError($path, 'Condition node must be an object.');

            return;
        }

        if ($this->isGroup($node)) {
            $this->validateGroup($entity, $node, $path, $depth, $errors);

            return;
        }

        $this->validateLeaf($entity, $node, $path, $errors);
    }

    /**
     * @param array<array-key, mixed> $group
     * @param list<ConditionValidationError> $errors
     */
    private function validateGroup(
        CrmAutomationEntity $entity,
        array $group,
        string $path,
        int $depth,
        array &$errors,
    ): void {
        if ($depth > self::MAX_DEPTH) {
            $errors[] = new ConditionValidationError(
                $path,
                sprintf('Conditions nesting depth must not exceed %d.', self::MAX_DEPTH),
            );

            return;
        }

        $logic = $group['logic'] ?? 'and';
        if (!is_string($logic) || !in_array(mb_strtolower($logic), ['and', 'or'], true)) {
            $errors[] = new ConditionValidationError(
                $path . '.logic',
                'Group logic must be "and" or "or".',
            );
        }

        $children = $group['conditions'] ?? $group['items'] ?? null;
        if (!is_array($children)) {
            $errors[] = new ConditionValidationError(
                $path . '.conditions',
                'Group must contain an array of conditions.',
            );

            return;
        }

        foreach ($children as $index => $child) {
            $this->validateNode(
                $entity,
                $child,
                $path . '.conditions.' . $index,
                $depth + 1,
                $errors,
            );
        }
    }

    /**
     * @param array<array-key, mixed> $node
     * @param list<ConditionValidationError> $errors
     */
    /**
     * @param array<array-key, mixed> $node
     * @param list<ConditionValidationError> $errors
     */
    private function validateLeaf(
        CrmAutomationEntity $entity,
        array $node,
        string $path,
        array &$errors,
    ): void {
        $field = $node['field'] ?? null;
        if (!is_string($field) || trim($field) === '') {
            $errors[] = new ConditionValidationError($path . '.field', 'Field is required and must be a string.');

            return;
        }

        $field = trim($field);
        if (!$this->fields->isKnownField($entity, $field)) {
            $errors[] = new ConditionValidationError(
                $path . '.field',
                sprintf('Field "%s" is not allowed for entity "%s".', $field, $entity->value),
            );

            return;
        }

        $operatorValue = $node['operator'] ?? null;
        if (!is_string($operatorValue) || $operatorValue === '') {
            $errors[] = new ConditionValidationError(
                $path . '.operator',
                'Operator is required and must be a string.',
            );

            return;
        }

        $operator = ConditionOperator::tryFrom($operatorValue);
        if ($operator === null) {
            $errors[] = new ConditionValidationError(
                $path . '.operator',
                sprintf('Unknown operator "%s".', $operatorValue),
            );

            return;
        }

        $definition = $this->fields->field($entity, $field);
        if ($definition !== null && !in_array($operator->value, $definition->operators, true)) {
            $errors[] = new ConditionValidationError(
                $path . '.operator',
                sprintf('Operator "%s" is not supported for field "%s".', $operator->value, $field),
            );
        }

        if ($operator->isUnary()) {
            return;
        }

        $hasValue = array_key_exists('value', $node);
        if ($operator->isChangeOperator() && !$hasValue) {
            return;
        }

        if (!$hasValue) {
            $errors[] = new ConditionValidationError($path . '.value', 'Value is required for this operator.');

            return;
        }

        $value = $node['value'];
        if ($this->isFieldReference($value)) {
            $this->validateFieldReference($entity, $value, $path . '.value', $errors);

            return;
        }

        if ($operator === ConditionOperator::Between) {
            if (!is_array($value) || !array_is_list($value) || count($value) !== 2) {
                $errors[] = new ConditionValidationError(
                    $path . '.value',
                    'Operator "between" requires an array of exactly two values.',
                );

                return;
            }

            foreach ($value as $index => $bound) {
                if ($this->isFieldReference($bound)) {
                    $this->validateFieldReference($entity, $bound, $path . '.value.' . $index, $errors);

                    continue;
                }
                $this->validateScalarValue($definition, $bound, $path . '.value.' . $index, $errors);
            }

            return;
        }

        if ($operator === ConditionOperator::In || $operator === ConditionOperator::NotIn) {
            if (!is_array($value) || !array_is_list($value)) {
                $errors[] = new ConditionValidationError(
                    $path . '.value',
                    sprintf('Operator "%s" requires an array of values.', $operator->value),
                );

                return;
            }

            foreach ($value as $index => $item) {
                if ($this->isFieldReference($item)) {
                    $this->validateFieldReference($entity, $item, $path . '.value.' . $index, $errors);

                    continue;
                }
                $this->validateScalarValue($definition, $item, $path . '.value.' . $index, $errors);
            }

            return;
        }

        if ($operator === ConditionOperator::FieldRef) {
            $this->validateFieldReference($entity, $value, $path . '.value', $errors);

            return;
        }

        $this->validateScalarValue($definition, $value, $path . '.value', $errors);
    }

    /**
     * @param list<ConditionValidationError> $errors
     */
    private function validateFieldReference(
        CrmAutomationEntity $entity,
        mixed $value,
        string $path,
        array &$errors,
    ): void {
        $reference = $this->fieldReferenceName($value);

        if ($reference === null) {
            $errors[] = new ConditionValidationError(
                $path,
                'Field reference must be a field name or {"field_ref": "field"}.',
            );

            return;
        }

        if (!$this->fields->isKnownField($entity, $reference)) {
            $errors[] = new ConditionValidationError(
                $path,
                sprintf('Referenced field "%s" is not allowed for entity "%s".', $reference, $entity->value),
            );
        }
    }

    /**
     * @param list<ConditionValidationError> $errors
     */
    private function validateScalarValue(
        ?FieldDefinition $definition,
        mixed $value,
        string $path,
        array &$errors,
    ): void {
        if ($value === null) {
            return;
        }

        if ($definition !== null && $definition->type === EntityFieldCatalog::TYPE_ARRAY) {
            $items = is_array($value) ? $value : [$value];
            foreach ($items as $item) {
                if (!is_scalar($item)) {
                    $errors[] = new ConditionValidationError($path, 'Array values must be scalars.');

                    return;
                }
                if (
                    $definition->enumValues !== null
                    && !in_array((string) $item, $definition->enumValues, true)
                ) {
                    $errors[] = new ConditionValidationError(
                        $path,
                        sprintf('Value must be one of: %s.', implode(', ', $definition->enumValues)),
                    );

                    return;
                }
            }

            return;
        }

        if (!is_scalar($value)) {
            $errors[] = new ConditionValidationError($path, 'Value must be a scalar or null.');

            return;
        }

        if ($definition === null) {
            return;
        }

        switch ($definition->type) {
            case EntityFieldCatalog::TYPE_INTEGER:
            case EntityFieldCatalog::TYPE_MONEY:
            case EntityFieldCatalog::TYPE_NUMBER:
                if (!is_numeric($value)) {
                    $errors[] = new ConditionValidationError($path, 'Value must be numeric.');
                }

                return;

            case EntityFieldCatalog::TYPE_BOOLEAN:
                if (!is_bool($value) && !in_array($value, [0, 1, '0', '1', 'true', 'false'], true)) {
                    $errors[] = new ConditionValidationError($path, 'Value must be boolean.');
                }

                return;

            case EntityFieldCatalog::TYPE_DATE:
            case EntityFieldCatalog::TYPE_DATETIME:
                if (!is_string($value) || strtotime($value) === false) {
                    $errors[] = new ConditionValidationError($path, 'Value must be a valid date/time string.');
                }

                return;

            case EntityFieldCatalog::TYPE_ENUM:
                if ($definition->enumValues !== null && !in_array((string) $value, $definition->enumValues, true)) {
                    $errors[] = new ConditionValidationError(
                        $path,
                        sprintf('Value must be one of: %s.', implode(', ', $definition->enumValues)),
                    );
                }

                return;
        }
    }

    /**
     * @param array<array-key, mixed> $group
     */
    private function evaluateGroup(array $group, ConditionContext $context): bool
    {
        $logic = mb_strtolower((string) ($group['logic'] ?? 'and'));
        $children = $group['conditions'] ?? $group['items'] ?? [];
        if (!is_array($children) || $children === []) {
            return $logic !== 'or';
        }

        if ($logic === 'or') {
            foreach ($children as $child) {
                if (!is_array($child)) {
                    continue;
                }
                $matched = $this->isGroup($child)
                    ? $this->evaluateGroup($child, $context)
                    : $this->evaluateLeaf($child, $context);
                if ($matched) {
                    return true;
                }
            }

            return false;
        }

        foreach ($children as $child) {
            if (!is_array($child)) {
                return false;
            }
            $matched = $this->isGroup($child)
                ? $this->evaluateGroup($child, $context)
                : $this->evaluateLeaf($child, $context);
            if (!$matched) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param array<array-key, mixed> $node
     */
    private function evaluateLeaf(array $node, ConditionContext $context): bool
    {
        $field = isset($node['field']) && is_string($node['field']) ? trim($node['field']) : '';
        $operator = isset($node['operator']) && is_string($node['operator'])
            ? ConditionOperator::tryFrom($node['operator'])
            : null;

        if ($field === '' || $operator === null) {
            return false;
        }

        $definition = $this->fields->field($context->entity, $field);
        $actual = $context->valueAfter($field);
        $value = $node['value'] ?? null;

        if ($operator === ConditionOperator::IsNull) {
            return $actual === null;
        }
        if ($operator === ConditionOperator::IsNotNull) {
            return $actual !== null;
        }

        if ($operator === ConditionOperator::ChangedFrom) {
            return $this->evaluateChanged($context, $field, $value, array_key_exists('value', $node), true);
        }
        if ($operator === ConditionOperator::ChangedTo) {
            return $this->evaluateChanged($context, $field, $value, array_key_exists('value', $node), false);
        }

        if ($operator === ConditionOperator::FieldRef) {
            $reference = $this->fieldReferenceName($value);

            return $reference !== null && $this->valuesEqual($actual, $context->valueAfter($reference));
        }

        if ($this->isFieldReference($value)) {
            $reference = $this->fieldReferenceName($value);
            if ($reference === null) {
                return false;
            }
            $value = $context->valueAfter($reference);
        }

        switch ($operator) {
            case ConditionOperator::Eq:
                return $this->valuesEqual($actual, $value);
            case ConditionOperator::Neq:
                return !$this->valuesEqual($actual, $value);
            case ConditionOperator::Gt:
                return $actual !== null && $value !== null && $this->compare($actual, $value, $definition) > 0;
            case ConditionOperator::Gte:
                return $actual !== null && $value !== null && $this->compare($actual, $value, $definition) >= 0;
            case ConditionOperator::Lt:
                return $actual !== null && $value !== null && $this->compare($actual, $value, $definition) < 0;
            case ConditionOperator::Lte:
                return $actual !== null && $value !== null && $this->compare($actual, $value, $definition) <= 0;
            case ConditionOperator::In:
                return $this->inList($actual, $value, $context);
            case ConditionOperator::NotIn:
                return !$this->inList($actual, $value, $context);
            case ConditionOperator::Contains:
                return $this->stringContains($actual, $value, false);
            case ConditionOperator::NotContains:
                return !$this->stringContains($actual, $value, false);
            case ConditionOperator::StartsWith:
                return $this->stringContains($actual, $value, true);
            case ConditionOperator::EndsWith:
                return $this->stringContains($actual, $value, false) && $this->stringEndsWith($actual, $value);
            case ConditionOperator::Between:
                return $this->between($actual, $value, $definition, $context);
            default:
                return false;
        }
    }

    private function evaluateChanged(
        ConditionContext $context,
        string $field,
        mixed $expected,
        bool $hasExpectedValue,
        bool $from,
    ): bool {
        $hasBefore = $context->hasBefore($field);
        $hasAfter = $context->hasAfter($field);
        $before = $context->valueBefore($field);
        $after = $context->valueAfter($field);

        $changed = $before !== $after || $hasBefore !== $hasAfter;
        if (!$changed) {
            return false;
        }

        if (!$hasExpectedValue) {
            return true;
        }

        $hasExpected = $from ? $hasBefore : $hasAfter;
        if (!$hasExpected) {
            return false;
        }

        if ($this->isFieldReference($expected)) {
            $reference = $this->fieldReferenceName($expected);
            if ($reference === null) {
                return false;
            }
            $expected = $context->valueAfter($reference);
        }

        return $this->valuesEqual($from ? $before : $after, $expected);
    }

    private function inList(mixed $actual, mixed $list, ConditionContext $context): bool
    {
        if (!is_array($list)) {
            return false;
        }

        foreach ($list as $item) {
            if ($this->isFieldReference($item)) {
                $reference = $this->fieldReferenceName($item);
                $item = $reference === null ? null : $context->valueAfter($reference);
            }

            if (is_array($actual)) {
                foreach ($actual as $actualItem) {
                    if ($this->valuesEqual($actualItem, $item)) {
                        return true;
                    }
                }

                continue;
            }

            if ($this->valuesEqual($actual, $item)) {
                return true;
            }
        }

        return false;
    }

    private function between(
        mixed $actual,
        mixed $bounds,
        ?FieldDefinition $definition,
        ConditionContext $context,
    ): bool {
        if ($actual === null || !is_array($bounds) || count($bounds) !== 2) {
            return false;
        }

        $values = array_values($bounds);
        foreach ($values as $index => $value) {
            if ($this->isFieldReference($value)) {
                $reference = $this->fieldReferenceName($value);
                $values[$index] = $reference === null ? null : $context->valueAfter($reference);
            }
        }

        return $this->compare($actual, $values[0], $definition) >= 0
            && $this->compare($actual, $values[1], $definition) <= 0;
    }

    private function stringContains(mixed $actual, mixed $needle, bool $starts): bool
    {
        if ($actual === null || $needle === null || !is_scalar($needle)) {
            return false;
        }

        if (is_array($actual)) {
            foreach ($actual as $item) {
                if ($this->valuesEqual($item, $needle)) {
                    return true;
                }
            }

            return false;
        }

        $haystack = (string) $actual;
        $needle = (string) $needle;
        if ($needle === '') {
            return true;
        }

        if ($starts) {
            return mb_stripos($haystack, $needle) === 0;
        }

        return mb_stripos($haystack, $needle) !== false;
    }

    private function stringEndsWith(mixed $actual, mixed $needle): bool
    {
        if ($actual === null || $needle === null || !is_scalar($needle)) {
            return false;
        }

        $haystack = mb_strtolower((string) $actual);
        $needle = mb_strtolower((string) $needle);

        return str_ends_with($haystack, $needle);
    }

    private function compare(mixed $left, mixed $right, ?FieldDefinition $definition): int
    {
        if ($left === null || $right === null) {
            return $left === $right ? 0 : ($left === null ? -1 : 1);
        }

        if (
            $definition !== null
            && in_array($definition->type, [EntityFieldCatalog::TYPE_DATE, EntityFieldCatalog::TYPE_DATETIME], true)
        ) {
            $leftTime = is_numeric($left) ? (int) $left : strtotime((string) $left);
            $rightTime = is_numeric($right) ? (int) $right : strtotime((string) $right);
            $leftTime = $leftTime === false ? 0 : $leftTime;
            $rightTime = $rightTime === false ? 0 : $rightTime;

            return $leftTime <=> $rightTime;
        }

        if (is_numeric($left) && is_numeric($right)) {
            return (float) $left <=> (float) $right;
        }

        return strcmp((string) $left, (string) $right);
    }

    private function valuesEqual(mixed $left, mixed $right): bool
    {
        if ($left === null || $right === null) {
            return $left === $right;
        }

        if (is_bool($left) || is_bool($right)) {
            return $this->toBool($left) === $this->toBool($right);
        }

        if (is_numeric($left) && is_numeric($right)) {
            return (float) $left === (float) $right;
        }

        if (is_array($left) || is_array($right)) {
            return $left === $right;
        }

        return (string) $left === (string) $right;
    }

    private function toBool(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        if (is_int($value)) {
            return $value !== 0;
        }

        return in_array(mb_strtolower((string) $value), ['1', 'true', 'yes', 'on'], true);
    }

    private function isFieldReference(mixed $value): bool
    {
        return is_array($value)
            && (array_key_exists('field_ref', $value) || array_key_exists('field', $value));
    }

    private function fieldReferenceName(mixed $value): ?string
    {
        if (is_string($value) && trim($value) !== '') {
            return trim($value);
        }
        if (!is_array($value)) {
            return null;
        }

        $candidate = $value['field_ref'] ?? $value['field'] ?? null;

        return is_string($candidate) && trim($candidate) !== '' ? trim($candidate) : null;
    }

    /**
     * Приводит «плоский» фильтр `{field: value}` к массиву условий eq.
     *
     * @param array<array-key, mixed> $conditions
     * @return array<array-key, mixed>
     */
    private function normalize(array $conditions): array
    {
        if ($conditions === [] || array_is_list($conditions) || $this->isGroup($conditions) || array_key_exists('field', $conditions)) {
            return $conditions;
        }

        $normalized = [];
        foreach ($conditions as $field => $value) {
            if (!is_string($field)) {
                continue;
            }
            $normalized[] = ['field' => $field, 'operator' => 'eq', 'value' => $value];
        }

        return $normalized;
    }

    private function isGroup(mixed $node): bool
    {
        if (!is_array($node) || array_key_exists('field', $node)) {
            return false;
        }

        foreach (self::GROUP_KEYS as $key) {
            if (array_key_exists($key, $node)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<array-key, mixed> $conditions
     * @param list<string> $paths
     */
    private function collectMatchedPaths(
        array $conditions,
        string $path,
        ConditionContext $context,
        array &$paths,
    ): void {
        if ($conditions === []) {
            return;
        }

        if (!array_is_list($conditions) && !$this->isGroup($conditions)) {
            if ($this->evaluateLeaf($conditions, $context)) {
                $paths[] = $path;
            }

            return;
        }

        if ($this->isGroup($conditions)) {
            $children = $conditions['conditions'] ?? $conditions['items'] ?? [];
            if (!is_array($children)) {
                return;
            }
            foreach ($children as $index => $child) {
                if (!is_array($child)) {
                    continue;
                }
                $this->collectMatchedPaths($child, $path . '.conditions.' . $index, $context, $paths);
            }

            return;
        }

        foreach ($conditions as $index => $node) {
            if (!is_array($node)) {
                continue;
            }
            $nodePath = $path . '.' . $index;
            if ($this->isGroup($node)) {
                $children = $node['conditions'] ?? $node['items'] ?? [];
                if (is_array($children)) {
                    foreach ($children as $childIndex => $child) {
                        if (is_array($child)) {
                            $this->collectMatchedPaths(
                                $child,
                                $nodePath . '.conditions.' . $childIndex,
                                $context,
                                $paths,
                            );
                        }
                    }
                }

                continue;
            }

            if ($this->evaluateLeaf($node, $context)) {
                $paths[] = $nodePath;
            }
        }
    }
}
