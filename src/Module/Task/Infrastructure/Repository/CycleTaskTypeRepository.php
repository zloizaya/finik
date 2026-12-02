<?php

declare(strict_types=1);

namespace App\Module\Task\Infrastructure\Repository;

use App\Module\Task\Domain\Entity\TaskType;
use App\Module\Task\Domain\Repository\TaskTypeRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\Database\DatabaseInterface;
use Cycle\ORM\EntityManagerInterface;
use Cycle\ORM\ORMInterface;

use function iterator_to_array;
use function mb_strtolower;
use function trim;

final class CycleTaskTypeRepository extends AbstractCycleRepository implements TaskTypeRepositoryInterface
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
        return TaskType::class;
    }

    public function findById(int $id): ?TaskType
    {
        $type = $this->repository()->findByPK($id);

        return $type instanceof TaskType ? $type : null;
    }

    public function findAll(bool $onlyActive = false): array
    {
        $select = $this->repository()->select();

        if ($onlyActive) {
            $select->andWhere('is_active', true);
        }

        /** @var list<TaskType> $types */
        $types = iterator_to_array(
            $select
                ->orderBy('sort_order', 'ASC')
                ->orderBy('id', 'ASC')
                ->fetchAll(),
            false,
        );

        return $types;
    }

    public function findByName(string $name): ?TaskType
    {
        $needle = mb_strtolower(trim($name));

        foreach ($this->findAll() as $type) {
            if (mb_strtolower(trim($type->getName())) === $needle) {
                return $type;
            }
        }

        return null;
    }

    public function existsByName(string $name, ?int $exceptId = null): bool
    {
        $needle = mb_strtolower(trim($name));

        foreach ($this->findAll() as $type) {
            if ($exceptId !== null && $type->getId() === $exceptId) {
                continue;
            }

            if (mb_strtolower(trim($type->getName())) === $needle) {
                return true;
            }
        }

        return false;
    }

    public function maxSortOrder(): int
    {
        $max = $this->database
            ->select()
            ->from('task_types')
            ->max('sort_order');

        return $max === null || $max === false ? 0 : (int) $max;
    }

    public function save(TaskType $type): void
    {
        $this->persist($type);
    }

    public function delete(TaskType $type): void
    {
        $this->deleteEntity($type);
    }
}
