<?php

declare(strict_types=1);

namespace App\Module\Deal\Domain\Repository;

use App\Module\Deal\Domain\Entity\DealCustomField;

interface DealCustomFieldRepositoryInterface
{
    public function findById(int $id): ?DealCustomField;

    public function findByCode(string $code): ?DealCustomField;

    /**
     * Стабильный порядок: sort_order ASC, id ASC.
     *
     * @return list<DealCustomField>
     */
    public function findAll(bool $includeArchived = false): array;

    /**
     * @param list<int> $ids
     *
     * @return list<DealCustomField>
     */
    public function findByIds(array $ids): array;

    public function existsByCode(string $code, ?int $exceptId = null): bool;

    public function existsByName(string $name, ?int $exceptId = null): bool;

    public function maxSortOrder(): int;

    public function save(DealCustomField $field): void;

    public function delete(DealCustomField $field): void;
}
