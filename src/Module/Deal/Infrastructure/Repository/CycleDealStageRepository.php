<?php

declare(strict_types=1);

namespace App\Module\Deal\Infrastructure\Repository;

use App\Module\Deal\Domain\Entity\DealStage;
use App\Module\Deal\Domain\Enum\DealStageGroup;
use App\Module\Deal\Domain\Repository\DealStageRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\Database\DatabaseInterface;
use Cycle\ORM\EntityManagerInterface;
use Cycle\ORM\ORMInterface;

use function iterator_to_array;

final class CycleDealStageRepository extends AbstractCycleRepository implements DealStageRepositoryInterface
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
        return DealStage::class;
    }

    public function findById(int $id): ?DealStage
    {
        $stage = $this->repository()->findByPK($id);

        return $stage instanceof DealStage ? $stage : null;
    }

    public function findByPipeline(int $pipelineId): array
    {
        /** @var list<DealStage> $stages */
        $stages = iterator_to_array(
            $this->repository()
                ->select()
                ->where('pipeline_id', $pipelineId)
                ->orderBy('sort_order', 'ASC')
                ->orderBy('id', 'ASC')
                ->fetchAll(),
            false,
        );

        return $stages;
    }

    public function findByPipelineAndGroup(int $pipelineId, DealStageGroup $group): array
    {
        /** @var list<DealStage> $stages */
        $stages = iterator_to_array(
            $this->repository()
                ->select()
                ->where('pipeline_id', $pipelineId)
                ->andWhere('stage_group', $group->value)
                ->orderBy('sort_order', 'ASC')
                ->orderBy('id', 'ASC')
                ->fetchAll(),
            false,
        );

        return $stages;
    }

    public function findAll(): array
    {
        /** @var list<DealStage> $stages */
        $stages = iterator_to_array(
            $this->repository()
                ->select()
                ->orderBy('pipeline_id', 'ASC')
                ->orderBy('sort_order', 'ASC')
                ->orderBy('id', 'ASC')
                ->fetchAll(),
            false,
        );

        return $stages;
    }

    public function existsByName(int $pipelineId, string $name, ?int $exceptId = null): bool
    {
        $select = $this->repository()
            ->select()
            ->where('pipeline_id', $pipelineId)
            ->andWhere('name', $name);

        if ($exceptId !== null) {
            $select->andWhere('id', '!=', $exceptId);
        }

        return $select->count() > 0;
    }

    public function countByPipeline(int $pipelineId): int
    {
        return $this->repository()
            ->select()
            ->where('pipeline_id', $pipelineId)
            ->count();
    }

    public function maxSortOrder(int $pipelineId): int
    {
        $max = $this->database
            ->select()
            ->from('deal_stages')
            ->where('pipeline_id', $pipelineId)
            ->max('sort_order');

        return $max === null || $max === false ? 0 : (int) $max;
    }

    public function save(DealStage $stage): void
    {
        $this->persist($stage);
    }

    public function delete(DealStage $stage): void
    {
        $this->deleteEntity($stage);
    }
}
