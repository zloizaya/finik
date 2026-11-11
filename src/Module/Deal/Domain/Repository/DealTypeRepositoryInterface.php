<?php

declare(strict_types=1);

namespace App\Module\Deal\Domain\Repository;

use App\Module\Deal\Domain\Entity\DealType;

interface DealTypeRepositoryInterface
{
    public function findById(int $id): ?DealType;

    /**
     * @return list<DealType>
     */
    public function findAll(bool $onlyActive = false): array;

    public function findByName(string $name): ?DealType;

    public function existsByName(string $name, ?int $exceptId = null): bool;

    public function maxSortOrder(): int;

    public function save(DealType $type): void;

    public function delete(DealType $type): void;
}
