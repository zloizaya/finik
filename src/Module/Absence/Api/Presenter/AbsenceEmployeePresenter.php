<?php

declare(strict_types=1);

namespace App\Module\Absence\Api\Presenter;

use App\Api\Shared\Presenter\PresenterInterface;

use function is_array;

/**
 * Сотрудник для календаря/фильтров отсутствий.
 *
 * `GET /users` доступен только администратору, поэтому модуль отдаёт
 * собственный справочник сотрудников через `GET /absences/employees`.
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

        $userId = (int) ($value['userId'] ?? 0);

        return [
            'userId' => $userId,
            'id' => $userId,
            'name' => (string) ($value['name'] ?? ''),
            'email' => (string) ($value['email'] ?? ''),
        ];
    }
}
