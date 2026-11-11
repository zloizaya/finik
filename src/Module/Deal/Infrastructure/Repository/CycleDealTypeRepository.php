<?php

declare(strict_types=1);

namespace App\Module\Deal\Infrastructure\Repository;

use App\Module\Deal\Domain\Entity\DealType;
use App\Module\Deal\Domain\Repository\DealTypeRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\Database\DatabaseInterface;
use Cycle\ORM\EntityManagerInterface;
use Cycle\ORM\ORMInterface;

use function iterator_to_array;

final class CycleDealTypeRepository extends AbstractCycleRepository implements DealTypeRepositoryInterface
{
    public function __construct(
        ORMInterface $orm,
        EntityManagerInterface $entityManager,
        private readonly DatabaseInterface $database,
    ) {
        parent::__construct($orm, $entityManager);
    }

    protected function entityClass(): string
    {
        return DealType::class;
    }

    public function findById(int $id): ?DealType
    {
        $type = $this->repository()->findByPK($id);

        return $type instanceof DealType ? $type : null;
    }

    public function findAll(bool $onlyActive = false): array
    {
        $select = $this->repository()->select();

        if ($onlyActive) {
            $select->andWhere('is_active', true);
        }

        /** @var list<DealType> $types */
        $types = iterator_to_array(
            $select
                ->orderBy('sort_order', 'ASC')
                ->orderBy('id', 'ASC')
                ->fetchAll(),
            false,
        );

        return $types;
    }

    public function findByName(string $name): ?DealType
    {
        $type = $this->repository()
            ->select()
            ->where('name', $name)
            ->fetchOne();

        return $type instanceof DealType ? $type : null;
    }

    public function existsByName(string $name, ?int $exceptId = null): bool
    {
        $select = $this->repository()
            ->select()
            ->where('name', $name);

        if ($exceptId !== null) {
            $select->andWhere('id', '!=', $exceptId);
        }

        return $select->count() > 0;
    }

    public function maxSortOrder(): int
    {
        $max = $this->database
            ->select()
            ->from('deal_types')
            ->max('sort_order');

        return $max === null || $max === false ? 0 : (int) $max;
    }

    public function save(DealType $type): void
    {
        $this->persist($type);
    }

    public function delete(DealType $type): void
    {
        $this->deleteEntity($type);
    }
}
