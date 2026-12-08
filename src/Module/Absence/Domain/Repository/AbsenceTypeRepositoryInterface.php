<?php

declare(strict_types=1);

namespace App\Module\Absence\Domain\Repository;

use App\Module\Absence\Domain\Entity\AbsenceType;

interface AbsenceTypeRepositoryInterface
{
    public function findById(int $id): ?AbsenceType;

    public function findByCode(string $code): ?AbsenceType;

    /**
     * @return list<AbsenceType>
     */
    public function findAll(bool $onlyActive = false): array;

    public function existsByCode(string $code, ?int $exceptId = null): bool;

    public function maxSortOrder(): int;

    public function save(AbsenceType $type): void;

    public function delete(AbsenceType $type): void;
}
