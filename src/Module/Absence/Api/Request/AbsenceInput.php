<?php

declare(strict_types=1);

namespace App\Module\Absence\Api\Request;

use Yiisoft\Validator\Rule\Date\Date;
use Yiisoft\Validator\Rule\Integer;
use Yiisoft\Validator\Rule\Length;
use Yiisoft\Validator\Rule\Required;
use Yiisoft\Validator\Rule\StringValue;
use Yiisoft\Validator\RuleInterface;

use function array_key_exists;
use function is_string;

/**
 * Нормализация и правила валидации тела запроса Absence API.
 *
 * Фронтенд присылает camelCase; для совместимости с ручными вызовами
 * поддерживаются snake_case-алиасы (`employee_id`, `type_id`, `start_date`, …).
 */
final class AbsenceInput
{
    /**
     * @param array<array-key, mixed> $input
     * @return array<array-key, mixed>
     */
    public static function normalize(array $input): array
    {
        $aliases = [
            'employee_id' => 'employeeId',
            'type_id' => 'typeId',
            'start_date' => 'startDate',
            'end_date' => 'endDate',
        ];
        // Старое subject-поле Absence больше не принимается: иначе PATCH
        // с одним userId молча завершался бы успехом, ничего не изменив.
        $ignored = ['userId' => true, 'user_id' => true];

        $result = [];
        foreach ($input as $key => $value) {
            if (is_string($key) && isset($ignored[$key])) {
                continue;
            }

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
            'employeeId' => [new Required(), new Integer(min: 1)],
            'typeId' => [new Required(), new Integer(min: 1)],
            'startDate' => [new Required(), new Date(format: 'php:Y-m-d')],
            'endDate' => [new Required(), new Date(format: 'php:Y-m-d')],
            'comment' => [new StringValue(skipOnEmpty: true), new Length(max: 2000, skipOnEmpty: true)],
        ];
    }

    /**
     * PATCH-семантика: правила только для присутствующих ключей.
     *
     * @param array<array-key, mixed> $data
     * @return array<string, list<RuleInterface>>
     */
    public static function updateRules(array $data): array
    {
        $rules = [];
        if (array_key_exists('employeeId', $data)) {
            $rules['employeeId'] = [new Integer(min: 1)];
        }
        if (array_key_exists('typeId', $data)) {
            $rules['typeId'] = [new Integer(min: 1)];
        }
        if (array_key_exists('startDate', $data)) {
            $rules['startDate'] = [new Date(format: 'php:Y-m-d')];
        }
        if (array_key_exists('endDate', $data)) {
            $rules['endDate'] = [new Date(format: 'php:Y-m-d')];
        }
        if (array_key_exists('comment', $data)) {
            $rules['comment'] = [new StringValue(skipOnEmpty: true), new Length(max: 2000, skipOnEmpty: true)];
        }

        return $rules;
    }

    /**
     * @param array<array-key, mixed> $data
     * @return array{employeeId: int, typeId: int, startDate: string, endDate: string, comment?: string|null}
     */
    public static function createPayload(array $data): array
    {
        $result = [
            'employeeId' => (int) $data['employeeId'],
            'typeId' => (int) $data['typeId'],
            'startDate' => (string) $data['startDate'],
            'endDate' => (string) $data['endDate'],
        ];
        if (array_key_exists('comment', $data)) {
            $result['comment'] = $data['comment'] === null || $data['comment'] === ''
                ? null
                : (string) $data['comment'];
        }

        return $result;
    }

    /**
     * @param array<array-key, mixed> $data
     * @return array{employeeId?: int, typeId?: int, startDate?: string, endDate?: string, comment?: string|null}
     */
    public static function updatePayload(array $data): array
    {
        $result = [];

        if (array_key_exists('employeeId', $data) && $data['employeeId'] !== null) {
            $result['employeeId'] = (int) $data['employeeId'];
        }
        if (array_key_exists('typeId', $data) && $data['typeId'] !== null) {
            $result['typeId'] = (int) $data['typeId'];
        }
        if (array_key_exists('startDate', $data) && is_string($data['startDate'])) {
            $result['startDate'] = $data['startDate'];
        }
        if (array_key_exists('endDate', $data) && is_string($data['endDate'])) {
            $result['endDate'] = $data['endDate'];
        }
        if (array_key_exists('comment', $data)) {
            $result['comment'] = $data['comment'] === null || $data['comment'] === ''
                ? null
                : (string) $data['comment'];
        }

        return $result;
    }
}
