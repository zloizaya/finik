<?php

declare(strict_types=1);

namespace App\Shared\CustomField\Domain\Repository;

use App\Shared\CustomField\Domain\Entity\CustomFieldDefinition;
use App\Shared\CustomField\Domain\Enum\CustomFieldEntityType;

interface CustomFieldDefinitionRepositoryInterface
{
    public function findById(int $id): ?CustomFieldDefinition;

    public function findByCode(CustomFieldEntityType $entityType, string $code): ?CustomFieldDefinition;

    /**
     * Стабильный порядок: sort_order ASC, id ASC.
     *
     * @return list<CustomFieldDefinition>
     */
    public function findAll(CustomFieldEntityType $entityType, bool $includeArchived = false): array;

    /**
     * @param list<int> $ids
     *
     * @return list<CustomFieldDefinition>
     */
    public function findByIds(CustomFieldEntityType $entityType, array $ids): array;

    public function existsByCode(CustomFieldEntityType $entityType, string $code, ?int $exceptId = null): bool;

    public function existsByName(CustomFieldEntityType $entityType, string $name, ?int $exceptId = null): bool;

    public function maxSortOrder(CustomFieldEntityType $entityType): int;

    public function save(CustomFieldDefinition $field): void;

    public function delete(CustomFieldDefinition $field): void;
}
