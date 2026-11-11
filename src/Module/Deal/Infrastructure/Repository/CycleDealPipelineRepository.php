<?php

declare(strict_types=1);

namespace App\Module\Deal\Infrastructure\Repository;

use App\Module\Deal\Domain\Entity\DealPipeline;
use App\Module\Deal\Domain\Repository\DealPipelineRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\Database\DatabaseInterface;
use Cycle\ORM\EntityManagerInterface;
use Cycle\ORM\ORMInterface;
use Cycle\ORM\Select;

use function iterator_to_array;

final class CycleDealPipelineRepository extends AbstractCycleRepository implements DealPipelineRepositoryInterface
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
        return DealPipeline::class;
    }

    public function findById(int $id): ?DealPipeline
    {
        $pipeline = $this->repository()->findByPK($id);

        return $pipeline instanceof DealPipeline ? $pipeline : null;
    }

    public function findAll(): array
    {
        /** @var list<DealPipeline> $pipelines */
        $pipelines = iterator_to_array(
            $this->repository()
                ->select()
                ->orderBy('sort_order', 'ASC')
                ->orderBy('id', 'ASC')
                ->fetchAll(),
            false,
        );

        return $pipelines;
    }

    public function findDefault(): ?DealPipeline
    {
        /** @var Select<DealPipeline> $select */
        $select = $this->repository()
            ->select()
            ->where('is_default', true)
            ->orderBy('sort_order', 'ASC')
            ->orderBy('id', 'ASC');

        $pipeline = $select->fetchOne();

        return $pipeline instanceof DealPipeline ? $pipeline : null;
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
            ->from('deal_pipelines')
            ->max('sort_order');

        return $max === null || $max === false ? 0 : (int) $max;
    }

    public function save(DealPipeline $pipeline): void
    {
        $this->persist($pipeline);
    }

    public function delete(DealPipeline $pipeline): void
    {
        $this->deleteEntity($pipeline);
    }
}
