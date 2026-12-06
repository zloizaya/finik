<?php

declare(strict_types=1);

namespace App\Tests\Support\Crm;

use App\Module\Crm\Domain\Entity\AmoEntityProduct;
use App\Module\Crm\Domain\Repository\AmoEntityProductRepositoryInterface;

final class FakeAmoEntityProductRepository implements AmoEntityProductRepositoryInterface
{
    /** @var list<AmoEntityProduct> */
    public array $items = [];

    public function find(string $accountId, string $entityType, string $entityId, string $productId): ?AmoEntityProduct
    {
        foreach ($this->items as $item) {
            if (
                $item->getAmoEntityType() === $entityType
                && $item->getAmoEntityId() === $entityId
                && $item->getAmoProductId() === $productId
            ) {
                return $item;
            }
        }

        return null;
    }

    public function findAll(string $accountId, ?string $entityType = null): array
    {
        return array_values(array_filter(
            $this->items,
            static fn(AmoEntityProduct $item): bool => $entityType === null
                || $item->getAmoEntityType() === $entityType,
        ));
    }

    public function save(AmoEntityProduct $link): void
    {
        $this->items[] = $link;
    }
}
