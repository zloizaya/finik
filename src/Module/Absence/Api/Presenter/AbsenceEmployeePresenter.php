<?php

declare(strict_types=1);

namespace App\Module\Absence\Api\Presenter;

use App\Api\Shared\Presenter\PresenterInterface;

use function is_array;

/**
 * Сотрудник для календаря/фильтров отсутствий.
 *
 * Источник — Payroll-справочник `employees` (`GET /absences/employees`),
 * поэтому сотрудник без системного пользователя тоже доступен. Admin-only
 * `GET /users` не используется.
 *
 * @implements PresenterInterface<mixed>
 */
final readonly class AbsenceEmployeePresenter implements PresenterInterface
{
    public function present(mixed $value): array
    {
        if (!is_array($value)) {
            return [];
        }

        return [
            'employeeId' => (int) ($value['employeeId'] ?? 0),
            'fullName' => (string) ($value['fullName'] ?? ''),
            'position' => (string) ($value['position'] ?? ''),
            'status' => (string) ($value['status'] ?? ''),
        ];
    }
}
