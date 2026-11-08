<?php

declare(strict_types=1);

namespace App\Module\TransactionTemplate\Infrastructure\Repository;

use App\Module\TransactionTemplate\Domain\Entity\TransactionTemplate;
use App\Module\TransactionTemplate\Domain\Repository\TransactionTemplateRepositoryInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\ORM\Select\QueryBuilder;

final class CycleTransactionTemplateRepository extends AbstractCycleRepository implements TransactionTemplateRepositoryInterface
{
    protected function entityClass(): string
    {
        return TransactionTemplate::class;
    }

    public function findById(int $id): ?TransactionTemplate
    {
        /** @var TransactionTemplate|null $template */
        $template = $this->repository()->select()
            ->where('id', $id)
            ->where('deletedAt', null)
            ->fetchOne();

        return $template;
    }

    public function findWithDeleted(int $id): ?TransactionTemplate
    {
        /** @var TransactionTemplate|null $template */
        $template = $this->repository()->select()->where('id', $id)->fetchOne();

        return $template;
    }

    public function findAllForUser(int $userId, ?array $legalEntityIds): array
    {
        /** @var list<TransactionTemplate> $items */
        $items = iterator_to_array(
            $this->repository()->select()
                ->where('deletedAt', null)
                ->orderBy('name', 'ASC')
                ->orderBy('id', 'ASC')
                ->fetchAll(),
            false,
        );

        return array_values(array_filter(
            $items,
            static function (TransactionTemplate $template) use ($userId, $legalEntityIds): bool {
                if ($template->getCreatedBy() === $userId) {
                    return true;
                }
                if (!$template->isShared()) {
                    return false;
                }

                return $legalEntityIds === null
                    || in_array($template->getLegalEntityId(), $legalEntityIds, true);
            },
        ));
    }

    public function findPage(
        PaginationParams $params,
        ?string $type = null,
        ?string $search = null,
        bool $activeOnly = true,
    ): PaginatedResult {
        $select = $this->repository()->select();
        if ($activeOnly) {
            $select = $select->where('deletedAt', null);
        }
        if ($type !== null && $type !== '') {
            $select = $select->where('type', $type);
        }
        if ($search !== null && $search !== '') {
            $term = '%' . $search . '%';
            $select = $select->where(static function (QueryBuilder $query) use ($term): void {
                $query->where('name', 'like', $term);
            });
        }

        /** @var PaginatedResult<TransactionTemplate> $result */
        $result = $this->paginate($select, ['name' => 'ASC', 'id' => 'ASC'], $params);

        return $result;
    }

    public function findByNameForUser(string $name, int $createdBy, ?int $legalEntityId): ?TransactionTemplate
    {
        /** @var list<TransactionTemplate> $items */
        $items = iterator_to_array(
            $this->repository()->select()
                ->where('deletedAt', null)
                ->where('createdBy', $createdBy)
                ->fetchAll(),
            false,
        );

        $needle = mb_strtolower(trim($name));
        foreach ($items as $item) {
            if (mb_strtolower($item->getName()) === $needle && $item->getLegalEntityId() === $legalEntityId) {
                return $item;
            }
        }

        return null;
    }

    public function save(TransactionTemplate $template): void
    {
        $this->persist($template);
    }

    public function delete(TransactionTemplate $template): void
    {
        $template->markDeleted();
        $this->persist($template);
    }
}
