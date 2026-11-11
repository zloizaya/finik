<?php

declare(strict_types=1);

namespace App\Module\Deal\Infrastructure\Repository;

use App\Module\Deal\Domain\Entity\DealTag;
use App\Module\Deal\Domain\Repository\DealTagLinkRepositoryInterface;
use App\Module\Deal\Domain\Repository\DealTagRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\Database\DatabaseInterface;
use Cycle\ORM\EntityManagerInterface;
use Cycle\ORM\ORMInterface;

use function implode;
use function iterator_to_array;

final class CycleDealTagRepository extends AbstractCycleRepository implements DealTagRepositoryInterface
{
    public function __construct(
        ORMInterface $orm,
        EntityManagerInterface $entityManager,
        private readonly DatabaseInterface $database,
        private readonly DealTagLinkRepositoryInterface $tagLinks,
    ) {
        parent::__construct($orm, $entityManager);
    }

    protected function entityClass(): string
    {
        return DealTag::class;
    }

    public function findById(int $id): ?DealTag
    {
        $tag = $this->repository()->findByPK($id);

        return $tag instanceof DealTag ? $tag : null;
    }

    public function findAll(bool $onlyActive = false): array
    {
        $select = $this->repository()->select();

        if ($onlyActive) {
            $select->andWhere('is_active', true);
        }

        /** @var list<DealTag> $tags */
        $tags = iterator_to_array(
            $select
                ->orderBy('sort_order', 'ASC')
                ->orderBy('id', 'ASC')
                ->fetchAll(),
            false,
        );

        return $tags;
    }

    public function findByName(string $name): ?DealTag
    {
        $tag = $this->repository()
            ->select()
            ->where('name', $name)
            ->fetchOne();

        return $tag instanceof DealTag ? $tag : null;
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
            ->from('deal_tags')
            ->max('sort_order');

        return $max === null || $max === false ? 0 : (int) $max;
    }

    public function findTagsByDeal(int $dealId): array
    {
        $tagIds = $this->tagLinks->findTagIdsByDeal($dealId);
        if ($tagIds === []) {
            return [];
        }

        /** @var list<DealTag> $tags */
        $tags = iterator_to_array(
            $this->repository()
                ->select()
                ->where('id', 'IN', $tagIds)
                ->orderBy('sort_order', 'ASC')
                ->orderBy('id', 'ASC')
                ->fetchAll(),
            false,
        );

        return $tags;
    }

    public function findTagIdsByDeal(int $dealId): array
    {
        return $this->tagLinks->findTagIdsByDeal($dealId);
    }

    public function syncTags(int $dealId, array $tagIds): void
    {
        $this->tagLinks->replaceForDeal($dealId, $tagIds);
    }

    public function countUsageByTagIds(array $tagIds): array
    {
        if ($tagIds === []) {
            return [];
        }

        $params = [];
        $placeholders = [];

        foreach ($tagIds as $index => $tagId) {
            $key = 'tagId' . $index;
            $placeholders[] = ':' . $key;
            $params[$key] = $tagId;
        }

        $sql = 'SELECT tag_id, COUNT(*)::int AS count '
            . 'FROM deal_tag_links '
            . 'WHERE tag_id IN (' . implode(', ', $placeholders) . ') '
            . 'GROUP BY tag_id';

        /** @var list<array{tag_id: int|string, count: int|string}> $rows */
        $rows = $this->database->query($sql, $params)->fetchAll();

        $usage = [];
        foreach ($tagIds as $tagId) {
            $usage[$tagId] = 0;
        }

        foreach ($rows as $row) {
            $usage[(int) $row['tag_id']] = (int) $row['count'];
        }

        return $usage;
    }

    public function save(DealTag $tag): void
    {
        $this->persist($tag);
    }

    public function delete(DealTag $tag): void
    {
        $this->deleteEntity($tag);
    }
}
