<?php

declare(strict_types=1);

namespace App\Shared\CustomField\Domain\Repository;

use App\Shared\CustomField\Domain\Entity\CustomFieldValueInterface;

interface CustomFieldValueRepositoryInterface
{
    public function findValue(int $fieldId, int $entityId): ?CustomFieldValueInterface;

    /**
     * @return list<CustomFieldValueInterface>
     */
    public function findByEntity(int $entityId): array;

    /**
     * Загрузка значений пачки сущностей одним запросом (без N+1).
     *
     * @param list<int> $entityIds
     *
     * @return array<int, list<CustomFieldValueInterface>> ключ — id сущности
     */
    public function findByEntities(array $entityIds): array;

    /**
     * Количество сущностей со значением поля. Уникальный индекс
     * `(field_id, entity_id)` гарантирует одну строку на сущность.
     */
    public function countDistinctEntities(int $fieldId): int;

    public function createValue(int $fieldId, int $entityId): CustomFieldValueInterface;

    public function save(CustomFieldValueInterface $value): void;

    public function delete(CustomFieldValueInterface $value): void;
}
