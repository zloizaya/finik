<?php

declare(strict_types=1);

namespace App\Module\Deal\Infrastructure\Repository;

use App\Module\Deal\Domain\Entity\DealCustomFieldValue;
use App\Module\Deal\Domain\Repository\DealCustomFieldValueRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\ORM\EntityManagerInterface;
use Cycle\ORM\ORMInterface;

use function iterator_to_array;

final class CycleDealCustomFieldValueRepository extends AbstractCycleRepository implements DealCustomFieldValueRepositoryInterface
{
    public function __construct(
        ORMInterface $orm,
        EntityManagerInterface $entityManager,
    ) {
        parent::__construct($orm, $entityManager);
    }

    protected function entityClass(): string
    {
        return DealCustomFieldValue::class;
    }

    public function findValue(int $fieldId, int $dealId): ?DealCustomFieldValue
    {
        /** @var DealCustomFieldValue|null $value */
        $value = $this->repository()
            ->select()
            ->where('field_id', $fieldId)
            ->andWhere('deal_id', $dealId)
            ->fetchOne();

        return $value;
    }

    public function findByDeal(int $dealId): array
    {
        /** @var list<DealCustomFieldValue> $values */
        $values = iterator_to_array(
            $this->repository()
                ->select()
                ->where('deal_id', $dealId)
                ->orderBy('id', 'ASC')
                ->fetchAll(),
            false,
        );

        return $values;
    }

    public function findByDeals(array $dealIds): array
    {
        if ($dealIds === []) {
            return [];
        }

        /** @var list<DealCustomFieldValue> $values */
        $values = iterator_to_array(
            $this->repository()
                ->select()
                ->where('deal_id', 'IN', $dealIds)
                ->orderBy('id', 'ASC')
                ->fetchAll(),
            false,
        );

        $result = [];
        foreach ($values as $value) {
            $result[$value->getDealId()][] = $value;
        }

        return $result;
    }

    public function countDistinctDeals(int $fieldId): int
    {
        return $this->repository()
            ->select()
            ->where('field_id', $fieldId)
            ->count();
    }

    public function save(DealCustomFieldValue $value): void
    {
        $this->persist($value);
    }

    public function delete(DealCustomFieldValue $value): void
    {
        $this->deleteEntity($value);
    }
}
