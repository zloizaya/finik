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

namespace App\Module\CrmAutomation\Application\Action;

use App\Module\CrmAutomation\Domain\Action\ActionValidationError;

use function array_is_list;
use function array_key_exists;
use function count;
use function in_array;
use function is_array;
use function is_bool;
use function is_float;
use function is_int;
use function is_string;
use function mb_strlen;
use function preg_match;
use function sprintf;

/**
 * Минимальный валидатор JSON Schema для параметров действий.
 *
 * Поддерживает подмножество, которое используют схемы action-types:
 * type (включая union и null), required, properties, additionalProperties,
 * enum, minimum/maximum, minLength/maxLength, pattern, items.
 *
 * Библиотеку JSON Schema не добавляем: зависимость уже транзитивная, а
 * собственный набор покрывает схемы модуля и не тянет тяжёлый runtime.
 */
final class JsonSchemaValidator
{
    /**
     * @param array<array-key, mixed> $schema
     * @return list<ActionValidationError>
     */
    public function validate(array $schema, mixed $value, string $path): array
    {
        $errors = [];
        $this->validateValue($schema, $value, $path, $errors);

        return $errors;
    }

    /**
     * @param array<array-key, mixed> $schema
     * @param list<ActionValidationError> $errors
     */
    public function validateValue(array $schema, mixed $value, string $path, array &$errors): void
    {
        $types = $this->types($schema);
        if ($types !== [] && !$this->matchesAnyType($types, $value)) {
            $errors[] = new ActionValidationError(
                $path,
                sprintf('Expected type %s.', implode('|', $types)),
            );

            return;
        }

        if ($value === null) {
            return;
        }

        if (isset($schema['enum']) && is_array($schema['enum']) && !in_array($value, $schema['enum'], true)) {
            $errors[] = new ActionValidationError(
                $path,
                'Value must be one of: ' . implode(', ', array_map(static fn(mixed $item): string => (string) $item, $schema['enum'])) . '.',
            );
        }

        if (is_int($value) || is_float($value)) {
            if (isset($schema['minimum']) && is_numeric($schema['minimum']) && $value < (float) $schema['minimum']) {
                $errors[] = new ActionValidationError($path, sprintf('Value must be >= %s.', $schema['minimum']));
            }
            if (isset($schema['maximum']) && is_numeric($schema['maximum']) && $value > (float) $schema['maximum']) {
                $errors[] = new ActionValidationError($path, sprintf('Value must be <= %s.', $schema['maximum']));
            }
        }

        if (is_string($value)) {
            $length = mb_strlen($value);
            if (isset($schema['minLength']) && $length < (int) $schema['minLength']) {
                $errors[] = new ActionValidationError(
                    $path,
                    sprintf('Value must be at least %d characters.', (int) $schema['minLength']),
                );
            }
            if (isset($schema['maxLength']) && $length > (int) $schema['maxLength']) {
                $errors[] = new ActionValidationError(
                    $path,
                    sprintf('Value must be at most %d characters.', (int) $schema['maxLength']),
                );
            }
            if (isset($schema['pattern']) && is_string($schema['pattern']) && $schema['pattern'] !== '' && preg_match($schema['pattern'], $value) !== 1) {
                $errors[] = new ActionValidationError($path, 'Value does not match the required pattern.');
            }
        }

        if (is_array($value)) {
            if (isset($schema['properties']) && is_array($schema['properties'])) {
                $required = $schema['required'] ?? [];
                if (is_array($required)) {
                    foreach ($required as $key) {
                        if (is_string($key) && !array_key_exists($key, $value)) {
                            $errors[] = new ActionValidationError(
                                $path . '.' . $key,
                                'Field is required.',
                            );
                        }
                    }
                }

                foreach ($schema['properties'] as $key => $propertySchema) {
                    if (!is_string($key) || !is_array($propertySchema) || !array_key_exists($key, $value)) {
                        continue;
                    }
                    $this->validateValue($propertySchema, $value[$key], $path . '.' . $key, $errors);
                }

                $additional = $schema['additionalProperties'] ?? true;
                if ($additional === false) {
                    $known = array_map('strval', array_keys($schema['properties']));
                    foreach ($value as $key => $_) {
                        if (is_string($key) && !in_array($key, $known, true)) {
                            $errors[] = new ActionValidationError(
                                $path . '.' . $key,
                                'Unknown parameter.',
                            );
                        }
                    }
                } elseif (is_array($additional)) {
                    $known = array_map('strval', array_keys($schema['properties']));
                    foreach ($value as $key => $item) {
                        if (is_string($key) && !in_array($key, $known, true)) {
                            $this->validateValue($additional, $item, $path . '.' . $key, $errors);
                        }
                    }
                }
            }

            if (isset($schema['items']) && is_array($schema['items'])) {
                foreach ($value as $index => $item) {
                    $this->validateValue($schema['items'], $item, $path . '.' . $index, $errors);
                }
            }

            if (($schema['type'] ?? null) === 'array' && !array_is_list($value)) {
                $errors[] = new ActionValidationError($path, 'Expected a JSON array.');
            }
        }

        if (isset($schema['minItems']) && is_array($value) && count($value) < (int) $schema['minItems']) {
            $errors[] = new ActionValidationError($path, sprintf('At least %d items are required.', (int) $schema['minItems']));
        }
    }

    /**
     * @param array<array-key, mixed> $schema
     * @return list<string>
     */
    private function types(array $schema): array
    {
        $type = $schema['type'] ?? null;
        if (is_string($type)) {
            return $type === '' ? [] : [$type];
        }
        if (is_array($type)) {
            $types = [];
            foreach ($type as $item) {
                if (is_string($item) && $item !== '') {
                    $types[] = $item;
                }
            }

            return $types;
        }

        return [];
    }

    /**
     * @param list<string> $types
     */
    private function matchesAnyType(array $types, mixed $value): bool
    {
        foreach ($types as $type) {
            $matches = match ($type) {
                'null' => $value === null,
                'string' => is_string($value),
                'integer' => is_int($value),
                'number' => is_int($value) || is_float($value),
                'boolean' => is_bool($value),
                'array' => is_array($value) && (array_is_list($value) || count($value) === 0),
                'object' => is_array($value) && (!array_is_list($value) || count($value) === 0),
                default => false,
            };

            if ($matches) {
                return true;
            }
        }

        return false;
    }
}
