<?php

declare(strict_types=1);

namespace App\Tests\Support\Crm;

use App\Module\Crm\Domain\Entity\CrmUserMapping;
use App\Module\Crm\Domain\Repository\CrmUserMappingRepositoryInterface;
use ReflectionProperty;

use function array_filter;
use function array_values;
use function in_array;

final class FakeCrmUserMappingRepository implements CrmUserMappingRepositoryInterface
{
    /** @var list<CrmUserMapping> */
    public array $items = [];

    private int $nextId = 1;

    public function findByAccount(string $accountId): array
    {
        /** @var list<CrmUserMapping> $items */
        $items = array_values(array_filter(
            $this->items,
            static fn(CrmUserMapping $mapping): bool => $mapping->getAccountId() === $accountId,
        ));

        return $items;
    }

    public function findByAmoUser(string $accountId, int $amoUserId): ?CrmUserMapping
    {
        foreach ($this->items as $mapping) {
            if ($mapping->getAccountId() === $accountId && $mapping->getAmoUserId() === $amoUserId) {
                return $mapping;
            }
        }

        return null;
    }

    public function findMappedFinikUserId(string $accountId, int $amoUserId): ?int
    {
        return $this->findByAmoUser($accountId, $amoUserId)?->getFinikUserId();
    }

    public function save(CrmUserMapping $mapping): void
    {
        if ($mapping->getId() === null) {
            (new ReflectionProperty(CrmUserMapping::class, 'id'))->setValue($mapping, $this->nextId++);
        }

        if (!in_array($mapping, $this->items, true)) {
            $this->items[] = $mapping;
        }
    }

    public function delete(CrmUserMapping $mapping): void
    {
        $this->items = array_values(array_filter(
            $this->items,
            static fn(CrmUserMapping $item): bool => $item !== $mapping,
        ));
    }
}
