<?php

declare(strict_types=1);

namespace App\Tests\Support\Crm;

use App\Module\Crm\Domain\Entity\AmoRawEntity;
use App\Module\Crm\Domain\Repository\AmoRawEntityRepositoryInterface;

final class FakeAmoRawEntityRepository implements AmoRawEntityRepositoryInterface
{
    /** @var array<string, AmoRawEntity> */
    public array $entities = [];

    public function findByKey(string $accountId, string $entityType, string $amoId): ?AmoRawEntity
    {
        return $this->entities[$amoId] ?? null;
    }

    public function findByKeys(string $accountId, string $entityType, array $amoIds): array
    {
        $result = [];
        foreach ($amoIds as $amoId) {
            if (isset($this->entities[$amoId])) {
                $result[$amoId] = $this->entities[$amoId];
            }
        }

        return $result;
    }

    public function findByType(string $accountId, string $entityType, int $limit = 0): array
    {
        $result = array_values(array_filter(
            $this->entities,
            static fn(AmoRawEntity $entity): bool => $entity->getEntityType() === $entityType,
        ));

        if ($limit > 0) {
            return array_slice($result, 0, $limit);
        }

        /** @var list<AmoRawEntity> $result */
        return $result;
    }

    public function countByType(string $accountId, string $entityType): int
    {
        return count($this->findByType($accountId, $entityType));
    }

    public function save(AmoRawEntity $entity): void
    {
        $this->entities[$entity->getAmoId()] = $entity;
    }

    public function saveAll(array $entities): void
    {
        foreach ($entities as $entity) {
            $this->save($entity);
        }
    }
}
