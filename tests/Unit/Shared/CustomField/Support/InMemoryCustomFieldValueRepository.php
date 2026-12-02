<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\CustomField\Support;

use App\Shared\CustomField\Domain\Entity\AbstractCustomFieldValue;
use App\Shared\CustomField\Domain\Entity\ContactCustomFieldValue;
use App\Shared\CustomField\Domain\Entity\CounterpartyCustomFieldValue;
use App\Shared\CustomField\Domain\Entity\CustomFieldValueInterface;
use App\Shared\CustomField\Domain\Entity\DealCustomFieldValue;
use App\Shared\CustomField\Domain\Enum\CustomFieldEntityType;
use App\Shared\CustomField\Domain\Repository\ContactCustomFieldValueRepositoryInterface;
use App\Shared\CustomField\Domain\Repository\CounterpartyCustomFieldValueRepositoryInterface;
use App\Shared\CustomField\Domain\Repository\DealCustomFieldValueRepositoryInterface;
use ReflectionProperty;

use function array_filter;
use function array_values;
use function count;
use function in_array;

final class InMemoryCustomFieldValueRepository implements DealCustomFieldValueRepositoryInterface, ContactCustomFieldValueRepositoryInterface, CounterpartyCustomFieldValueRepositoryInterface
{
    /** @var array<int, CustomFieldValueInterface> */
    public array $items = [];

    private int $nextId = 1;

    public function __construct(
        private readonly CustomFieldEntityType $entityType,
    ) {
    }

    public function findValue(int $fieldId, int $entityId): ?CustomFieldValueInterface
    {
        foreach ($this->items as $value) {
            if ($value->getFieldId() === $fieldId && $value->getEntityId() === $entityId) {
                return $value;
            }
        }

        return null;
    }

    public function findByEntity(int $entityId): array
    {
        return array_values(array_filter(
            $this->items,
            static fn(CustomFieldValueInterface $value): bool => $value->getEntityId() === $entityId,
        ));
    }

    public function findByEntities(array $entityIds): array
    {
        $result = [];
        foreach ($this->items as $value) {
            if (in_array($value->getEntityId(), $entityIds, true)) {
                $result[$value->getEntityId()][] = $value;
            }
        }

        return $result;
    }

    public function countDistinctEntities(int $fieldId): int
    {
        $entityIds = [];
        foreach ($this->items as $value) {
            if ($value->getFieldId() === $fieldId) {
                $entityIds[$value->getEntityId()] = true;
            }
        }

        return count($entityIds);
    }

    public function createValue(int $fieldId, int $entityId): CustomFieldValueInterface
    {
        return match ($this->entityType) {
            CustomFieldEntityType::Deal => new DealCustomFieldValue($fieldId, $entityId),
            CustomFieldEntityType::Contact => new ContactCustomFieldValue($fieldId, $entityId),
            CustomFieldEntityType::Counterparty => new CounterpartyCustomFieldValue($fieldId, $entityId),
        };
    }

    public function save(CustomFieldValueInterface $value): void
    {
        if ($value->getId() === null) {
            $property = new ReflectionProperty(AbstractCustomFieldValue::class, 'id');
            $property->setValue($value, $this->nextId++);
        }

        $id = $value->getId();
        if ($id !== null) {
            $this->items[$id] = $value;
        }
    }

    public function delete(CustomFieldValueInterface $value): void
    {
        $id = $value->getId();
        if ($id !== null) {
            unset($this->items[$id]);
        }
    }
}
