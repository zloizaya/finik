<?php

declare(strict_types=1);

namespace App\Module\Employee\Domain\Service;

use DateTimeImmutable;

interface EmployeeCalendarServiceInterface
{
    /**
     * События календаря за период (даты включительно).
     *
     * @param list<\App\Module\Employee\Domain\Enum\EmployeeCalendarEventType>|null $types null — все типы
     * @return list<array{
     *     date: string,
     *     type: string,
     *     employeeId: int,
     *     employeeName: string,
     *     title: string,
     *     meta: array<string, scalar|null>
     * }>
     */
    public function eventsBetween(DateTimeImmutable $from, DateTimeImmutable $to, ?array $types = null): array;

    /**
     * События по строковым параметрам запроса (`Y-m-d`, `types` через запятую).
     *
     * @return list<array{
     *     date: string,
     *     type: string,
     *     employeeId: int,
     *     employeeName: string,
     *     title: string,
     *     meta: array<string, scalar|null>
     * }>
     * @throws \InvalidArgumentException неверные даты или типы
     */
    public function events(string $from, string $to, ?string $types = null): array;
}
