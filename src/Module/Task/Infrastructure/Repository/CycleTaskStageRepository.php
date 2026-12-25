<?php

declare(strict_types=1);

namespace App\Module\Task\Infrastructure\Repository;

use App\Module\Task\Domain\Entity\TaskStage;
use App\Module\Task\Domain\Repository\TaskStageRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\Database\DatabaseInterface;
use Cycle\ORM\EntityManagerInterface;
use Cycle\ORM\ORMInterface;

use function iterator_to_array;
use function mb_strtolower;
use function trim;

final class CycleTaskStageRepository extends AbstractCycleRepository implements TaskStageRepositoryInterface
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
        return TaskStage::class;
    }

    public function findById(int $id): ?TaskStage
    {
        $stage = $this->repository()->findByPK($id);

        return $stage instanceof TaskStage ? $stage : null;
    }

    public function findAll(): array
    {
        /** @var list<TaskStage> $items */
        $items = iterator_to_array(
            $this->repository()
                ->select()
                ->orderBy('workspace_id', 'ASC')
                ->orderBy('sort_order', 'ASC')
                ->orderBy('id', 'ASC')
                ->fetchAll(),
            false,
        );

        return $items;
    }

    public function findByWorkspace(int $workspaceId): array
    {
        /** @var list<TaskStage> $items */
        $items = iterator_to_array(
            $this->repository()
                ->select()
                ->where('workspace_id', $workspaceId)
                ->orderBy('sort_order', 'ASC')
                ->orderBy('id', 'ASC')
                ->fetchAll(),
            false,
        );

        return $items;
    }

    public function existsByName(int $workspaceId, string $name, ?int $exceptId = null): bool
    {
        $needle = mb_strtolower(trim($name));

        foreach ($this->findByWorkspace($workspaceId) as $stage) {
            if ($exceptId !== null && $stage->getId() === $exceptId) {
                continue;
            }
            if (mb_strtolower(trim($stage->getName())) === $needle) {
                return true;
            }
        }

        return false;
    }

    public function countByWorkspace(int $workspaceId): int
    {
        return $this->repository()
            ->select()
            ->where('workspace_id', $workspaceId)
            ->count();
    }

    public function maxSortOrder(int $workspaceId): int
    {
        $max = $this->database
            ->select()
            ->from('task_stages')
            ->where('workspace_id', $workspaceId)
            ->max('sort_order');

        return $max === null || $max === false ? 0 : (int) $max;
    }

    public function save(TaskStage $stage): void
    {
        $this->persist($stage);
    }

    public function delete(TaskStage $stage): void
    {
        $this->deleteEntity($stage);
    }
}
