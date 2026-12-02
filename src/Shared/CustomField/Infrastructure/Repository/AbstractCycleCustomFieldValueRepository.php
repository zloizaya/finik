<?php

declare(strict_types=1);

namespace App\Shared\CustomField\Infrastructure\Repository;

use App\Shared\CustomField\Domain\Entity\CustomFieldValueInterface;
use App\Shared\CustomField\Domain\Repository\CustomFieldValueRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;

use function iterator_to_array;

/**
 * Общая реализация репозитория значений: конкретный класс задаёт таблицу,
 * колонку владельца и фабрику сущности.
 */
abstract class AbstractCycleCustomFieldValueRepository extends AbstractCycleRepository implements CustomFieldValueRepositoryInterface
{
    /**
     * Колонка FK на сущность-владельца (deal_id/contact_id/counterparty_id).
     */
    abstract protected function entityColumn(): string;

    abstract public function createValue(int $fieldId, int $entityId): CustomFieldValueInterface;

    public function findValue(int $fieldId, int $entityId): ?CustomFieldValueInterface
    {
        $value = $this->repository()
            ->select()
            ->where('field_id', $fieldId)
            ->andWhere($this->entityColumn(), $entityId)
            ->fetchOne();

        return $value instanceof CustomFieldValueInterface ? $value : null;
    }

    public function findByEntity(int $entityId): array
    {
        /** @var list<CustomFieldValueInterface> $values */
        $values = iterator_to_array(
            $this->repository()
                ->select()
                ->where($this->entityColumn(), $entityId)
                ->orderBy('id', 'ASC')
                ->fetchAll(),
            false,
        );

        return $values;
    }

    public function findByEntities(array $entityIds): array
    {
        if ($entityIds === []) {
            return [];
        }

        /** @var list<CustomFieldValueInterface> $values */
        $values = iterator_to_array(
            $this->repository()
                ->select()
                ->where($this->entityColumn(), 'IN', $entityIds)
                ->orderBy('id', 'ASC')
                ->fetchAll(),
            false,
        );

        $result = [];
        foreach ($values as $value) {
            $result[$value->getEntityId()][] = $value;
        }

        return $result;
    }

    public function countDistinctEntities(int $fieldId): int
    {
        return $this->repository()
            ->select()
            ->where('field_id', $fieldId)
            ->count();
    }

    public function save(CustomFieldValueInterface $value): void
    {
        $this->persist($value);
    }

    public function delete(CustomFieldValueInterface $value): void
    {
        $this->deleteEntity($value);
    }
}
