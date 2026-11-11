<?php

declare(strict_types=1);

namespace App\Module\Deal\Infrastructure\Repository;

use App\Module\Deal\Domain\Entity\DealTag;
use App\Module\Deal\Domain\Repository\DealTagLinkRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\Database\DatabaseInterface;
use Cycle\ORM\EntityManagerInterface;
use Cycle\ORM\ORMInterface;

use function array_unique;
use function array_values;

/**
 * Связь many-to-many `deal_tag_links`: отдельной сущности нет, операции идут
 * через Cycle DBAL. Наследуем общий базовый класс ради единого жизненного
 * цикла DI; ORM-репозиторий здесь не используется.
 */
final class CycleDealTagLinkRepository extends AbstractCycleRepository implements DealTagLinkRepositoryInterface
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
        return DealTag::class;
    }

    public function findTagIdsByDeal(int $dealId): array
    {
        /** @var list<array{tag_id: int|string}> $rows */
        $rows = $this->database
            ->select('tag_id')
            ->from('deal_tag_links')
            ->where('deal_id', $dealId)
            ->orderBy('tag_id', 'ASC')
            ->fetchAll();

        $ids = [];
        foreach ($rows as $row) {
            $ids[] = (int) $row['tag_id'];
        }

        return $ids;
    }

    public function replaceForDeal(int $dealId, array $tagIds): void
    {
        $unique = array_values(array_unique($tagIds));

        $this->database->transaction(function () use ($dealId, $unique): void {
            $this->deleteByDeal($dealId);

            if ($unique === []) {
                return;
            }

            $rows = [];
            foreach ($unique as $tagId) {
                $rows[] = ['deal_id' => $dealId, 'tag_id' => $tagId];
            }

            $this->database
                ->insert('deal_tag_links')
                ->columns('deal_id', 'tag_id')
                ->values($rows)
                ->run();
        });
    }

    public function add(int $dealId, int $tagId): void
    {
        $exists = $this->database
            ->select()
            ->from('deal_tag_links')
            ->where('deal_id', $dealId)
            ->where('tag_id', $tagId)
            ->count() > 0;

        if ($exists) {
            return;
        }

        $this->database
            ->insert('deal_tag_links')
            ->columns('deal_id', 'tag_id')
            ->values(['deal_id' => $dealId, 'tag_id' => $tagId])
            ->run();
    }

    public function remove(int $dealId, int $tagId): void
    {
        $this->database
            ->delete('deal_tag_links')
            ->where('deal_id', $dealId)
            ->where('tag_id', $tagId)
            ->run();
    }

    public function deleteByDeal(int $dealId): void
    {
        $this->database
            ->delete('deal_tag_links')
            ->where('deal_id', $dealId)
            ->run();
    }
}
