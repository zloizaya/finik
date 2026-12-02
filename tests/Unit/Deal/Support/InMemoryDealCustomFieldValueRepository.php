<?php

declare(strict_types=1);

namespace App\Tests\Unit\Deal\Support;

use App\Module\Deal\Domain\Entity\DealCustomFieldValue;
use App\Module\Deal\Domain\Repository\DealCustomFieldValueRepositoryInterface;
use ReflectionProperty;

use function array_values;

final class InMemoryDealCustomFieldValueRepository implements DealCustomFieldValueRepositoryInterface
{
    /** @var array<int, DealCustomFieldValue> */
    public array $items = [];

    private int $nextId = 1;

    public function findValue(int $fieldId, int $dealId): ?DealCustomFieldValue
    {
        foreach ($this->items as $value) {
            if ($value->getFieldId() === $fieldId && $value->getDealId() === $dealId) {
                return $value;
            }
        }

        return null;
    }

    public function findByDeal(int $dealId): array
    {
        return array_values(array_filter(
            $this->items,
            static fn(DealCustomFieldValue $value): bool => $value->getDealId() === $dealId,
        ));
    }

    public function findByDeals(array $dealIds): array
    {
        $result = [];
        foreach ($this->items as $value) {
            if (in_array($value->getDealId(), $dealIds, true)) {
                $result[$value->getDealId()][] = $value;
            }
        }

        return $result;
    }

    public function countDistinctDeals(int $fieldId): int
    {
        $dealIds = [];
        foreach ($this->items as $value) {
            if ($value->getFieldId() === $fieldId) {
                $dealIds[$value->getDealId()] = true;
            }
        }

        return count($dealIds);
    }

    public function save(DealCustomFieldValue $value): void
    {
        if ($value->getId() === null) {
            $property = new ReflectionProperty(DealCustomFieldValue::class, 'id');
            $property->setValue($value, $this->nextId++);
        }

        $id = $value->getId();
        if ($id !== null) {
            $this->items[$id] = $value;
        }
    }

    public function delete(DealCustomFieldValue $value): void
    {
        $id = $value->getId();
        if ($id !== null) {
            unset($this->items[$id]);
        }
    }
}
