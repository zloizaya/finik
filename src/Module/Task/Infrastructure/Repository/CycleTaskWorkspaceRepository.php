<?php

declare(strict_types=1);

namespace App\Module\Task\Infrastructure\Repository;

use App\Module\Task\Domain\Entity\TaskWorkspace;
use App\Module\Task\Domain\Repository\TaskWorkspaceRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\Database\DatabaseInterface;
use Cycle\ORM\EntityManagerInterface;
use Cycle\ORM\ORMInterface;

use function iterator_to_array;
use function mb_strtolower;
use function trim;

final class CycleTaskWorkspaceRepository extends AbstractCycleRepository implements TaskWorkspaceRepositoryInterface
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
        return TaskWorkspace::class;
    }

    public function findById(int $id): ?TaskWorkspace
    {
        $workspace = $this->repository()->findByPK($id);

        return $workspace instanceof TaskWorkspace ? $workspace : null;
    }

    public function findAll(): array
    {
        /** @var list<TaskWorkspace> $items */
        $items = iterator_to_array(
            $this->repository()
                ->select()
                ->orderBy('sort_order', 'ASC')
                ->orderBy('id', 'ASC')
                ->fetchAll(),
            false,
        );

        return $items;
    }

    public function findDefault(): ?TaskWorkspace
    {
        /** @var TaskWorkspace|null $workspace */
        $workspace = $this->repository()
            ->select()
            ->where('is_default', true)
            ->orderBy('sort_order', 'ASC')
            ->orderBy('id', 'ASC')
            ->limit(1)
            ->fetchOne();

        return $workspace;
    }

    public function findByName(string $name): ?TaskWorkspace
    {
        $needle = mb_strtolower(trim($name));

        foreach ($this->findAll() as $workspace) {
            if (mb_strtolower(trim($workspace->getName())) === $needle) {
                return $workspace;
            }
        }

        return null;
    }

    public function existsByName(string $name, ?int $exceptId = null): bool
    {
        $needle = mb_strtolower(trim($name));

        foreach ($this->findAll() as $workspace) {
            if ($exceptId !== null && $workspace->getId() === $exceptId) {
                continue;
            }

            if (mb_strtolower(trim($workspace->getName())) === $needle) {
                return true;
            }
        }

        return false;
    }

    public function maxSortOrder(): int
    {
        $max = $this->database
            ->select()
            ->from('task_workspaces')
            ->max('sort_order');

        return $max === null || $max === false ? 0 : (int) $max;
    }

    public function save(TaskWorkspace $workspace): void
    {
        $this->persist($workspace);
    }

    public function delete(TaskWorkspace $workspace): void
    {
        $this->deleteEntity($workspace);
    }
}
