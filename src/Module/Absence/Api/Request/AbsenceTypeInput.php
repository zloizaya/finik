<?php

declare(strict_types=1);

namespace App\Module\Absence\Api\Request;

use Yiisoft\Validator\Rule\BooleanValue;
use Yiisoft\Validator\Rule\Integer;
use Yiisoft\Validator\Rule\Length;
use Yiisoft\Validator\Rule\Regex;
use Yiisoft\Validator\Rule\Required;
use Yiisoft\Validator\Rule\StringValue;
use Yiisoft\Validator\RuleInterface;

use function array_key_exists;
use function is_string;

/**
 * Нормализация и правила валидации типа отсутствия.
 */
final class AbsenceTypeInput
{
    public const CODE_PATTERN = '/^[a-z][a-z0-9_]{0,31}$/';
    public const COLOR_PATTERN = '/^#[0-9A-Fa-f]{6}$/';

    /**
     * @param array<array-key, mixed> $input
     * @return array<array-key, mixed>
     */
    public static function normalize(array $input): array
    {
        $aliases = [
            'sort_order' => 'sortOrder',
            'is_active' => 'isActive',
        ];

        $result = [];
        foreach ($input as $key => $value) {
            $normalized = is_string($key) ? ($aliases[$key] ?? $key) : $key;
            $result[$normalized] = $value;
        }

        return $result;
    }

    /**
     * @return array<string, list<RuleInterface>>
     */
    public static function createRules(): array
    {
        return [
            'name' => [new Required(), new StringValue(), new Length(min: 1, max: 128)],
            'code' => [
                new Required(),
                new StringValue(),
                new Length(min: 1, max: 32),
                new Regex(self::CODE_PATTERN),
            ],
            'color' => [new Regex(self::COLOR_PATTERN, skipOnEmpty: true)],
            'sortOrder' => [new Integer(min: 0, skipOnEmpty: true)],
            'isActive' => [new BooleanValue(skipOnEmpty: true)],
        ];
    }

    /**
     * @param array<array-key, mixed> $data
     * @return array<string, list<RuleInterface>>
     */
    public static function updateRules(array $data): array
    {
        $rules = [];
        if (array_key_exists('name', $data)) {
            $rules['name'] = [new StringValue(), new Length(min: 1, max: 128)];
        }
        if (array_key_exists('code', $data)) {
            $rules['code'] = [
                new StringValue(),
                new Length(min: 1, max: 32),
                new Regex(self::CODE_PATTERN),
            ];
        }
        if (array_key_exists('color', $data)) {
            $rules['color'] = [new Regex(self::COLOR_PATTERN, skipOnEmpty: true)];
        }
        if (array_key_exists('sortOrder', $data)) {
            $rules['sortOrder'] = [new Integer(min: 0)];
        }
        if (array_key_exists('isActive', $data)) {
            $rules['isActive'] = [new BooleanValue()];
        }

        return $rules;
    }

    /**
     * @param array<array-key, mixed> $data
     * @return array{name: string, code: string, color?: string|null, sortOrder?: int, isActive?: bool}
     */
    public static function createPayload(array $data): array
    {
        $result = [
            'name' => (string) $data['name'],
            'code' => (string) $data['code'],
        ];
        if (array_key_exists('color', $data)) {
            $result['color'] = $data['color'] === null || $data['color'] === ''
                ? null
                : (string) $data['color'];
        }
        if (array_key_exists('sortOrder', $data) && $data['sortOrder'] !== null) {
            $result['sortOrder'] = (int) $data['sortOrder'];
        }
        if (array_key_exists('isActive', $data) && $data['isActive'] !== null) {
            $result['isActive'] = (bool) $data['isActive'];
        }

        return $result;
    }

    /**
     * @param array<array-key, mixed> $data
     * @return array{name?: string, code?: string, color?: string|null, sortOrder?: int, isActive?: bool}
     */
    public static function updatePayload(array $data): array
    {
        $result = [];

        if (array_key_exists('name', $data) && is_string($data['name'])) {
            $result['name'] = $data['name'];
        }
        if (array_key_exists('code', $data) && is_string($data['code'])) {
            $result['code'] = $data['code'];
        }
        if (array_key_exists('color', $data)) {
            $result['color'] = $data['color'] === null || $data['color'] === ''
                ? null
                : (string) $data['color'];
        }
        if (array_key_exists('sortOrder', $data) && $data['sortOrder'] !== null) {
            $result['sortOrder'] = (int) $data['sortOrder'];
        }
        if (array_key_exists('isActive', $data) && $data['isActive'] !== null) {
            $result['isActive'] = (bool) $data['isActive'];
        }

        return $result;
    }
}
