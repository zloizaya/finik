<?php

declare(strict_types=1);

namespace App\Tests\Support\Crm;

use App\Module\Crm\Domain\Entity\AmoEntityMapping;
use App\Module\Crm\Domain\Repository\AmoEntityMappingRepositoryInterface;

final class FakeAmoEntityMappingRepository implements AmoEntityMappingRepositoryInterface
{
    /** @var array<string, AmoEntityMapping> */
    public array $byAmo = [];

    /** @var list<AmoEntityMapping> */
    public array $items = [];

    public function add(string $accountId, string $amoType, string $amoId, AmoEntityMapping $mapping): void
    {
        $this->byAmo[$this->key($accountId, $amoType, $amoId)] = $mapping;
        $this->items[] = $mapping;
    }

    public function findByAmo(string $accountId, string $amoType, string $amoId): ?AmoEntityMapping
    {
        return $this->byAmo[$this->key($accountId, $amoType, $amoId)] ?? null;
    }

    public function findByFinik(string $accountId, string $finikType, int $finikId): ?AmoEntityMapping
    {
        foreach ($this->items as $mapping) {
            if ($mapping->getFinikEntityId() === $finikId) {
                return $mapping;
            }
        }

        return null;
    }

    public function countByAmoType(string $accountId, string $amoType): int
    {
        $prefix = $accountId . '|' . $amoType . '|';
        $count = 0;
        foreach (array_keys($this->byAmo) as $key) {
            if (str_starts_with($key, $prefix)) {
                ++$count;
            }
        }

        return $count;
    }

    public function save(AmoEntityMapping $mapping): void
    {
        $this->items[] = $mapping;
    }

    public function delete(AmoEntityMapping $mapping): void
    {
        $this->items = array_values(array_filter(
            $this->items,
            static fn(AmoEntityMapping $item): bool => $item !== $mapping,
        ));
    }

    private function key(string $accountId, string $amoType, string $amoId): string
    {
        return $accountId . '|' . $amoType . '|' . $amoId;
    }
}
