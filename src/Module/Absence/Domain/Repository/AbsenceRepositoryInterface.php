<?php

declare(strict_types=1);

namespace App\Module\Absence\Domain\Repository;

use App\Module\Absence\Domain\Entity\Absence;
use DateTimeImmutable;

interface AbsenceRepositoryInterface
{
    public function findById(int $id): ?Absence;

    /**
     * Активное (не удалённое) отсутствие сотрудника, пересекающееся с периодом.
     * Даты включительно; `$exceptId` исключает саму запись при обновлении.
     */
    public function findOverlapping(
        int $employeeId,
        DateTimeImmutable $startDate,
        DateTimeImmutable $endDate,
        ?int $exceptId = null,
    ): ?Absence;

    /**
     * Пересекающиеся с периодом отсутствия. Удалённые строки не возвращаются.
     *
     * @param array{from?: DateTimeImmutable|null, to?: DateTimeImmutable|null, employeeId?: int|null, typeId?: int|null} $filters
     * @return list<Absence>
     */
    public function findAll(array $filters = []): array;

    /**
     * Количество использований типа. Учитывает мягко удалённые строки:
     * внешний ключ `type_id` — RESTRICT, поэтому тип нельзя удалить, пока
     * существует хотя бы одна (в том числе удалённая) запись.
     */
    public function countByType(int $typeId): int;

    public function save(Absence $absence): void;
}
