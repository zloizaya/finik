<?php

declare(strict_types=1);

namespace App\Module\Deal\Infrastructure\Repository;

use App\Module\Deal\Domain\Entity\Deal;
use App\Module\Deal\Domain\Enum\DealStatus;
use App\Module\Deal\Domain\Repository\DealRepositoryInterface;
use App\Module\Deal\Domain\ValueObject\DealStageTotals;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\Database\DatabaseInterface;
use Cycle\ORM\EntityManagerInterface;
use Cycle\ORM\ORMInterface;
use Cycle\ORM\Select;
use Cycle\ORM\Select\QueryBuilder;
use DateTimeImmutable;

use function implode;
use function iterator_to_array;
use function trim;

final class CycleDealRepository extends AbstractCycleRepository implements DealRepositoryInterface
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
        return Deal::class;
    }

    public function findById(int $id): ?Deal
    {
        /** @var Deal|null $deal */
        $deal = $this->repository()
            ->select()
            ->where('id', $id)
            ->andWhere('deleted_at', null)
            ->fetchOne();

        return $deal;
    }

    public function findByIdForUpdate(int $id): ?Deal
    {
        /** @var Deal|null $deal */
        $deal = $this->repository()
            ->select()
            ->where('id', $id)
            ->andWhere('deleted_at', null)
            ->forUpdate()
            ->fetchOne();

        return $deal;
    }

    public function findWithDeleted(int $id): ?Deal
    {
        $deal = $this->repository()->findByPK($id);

        return $deal instanceof Deal ? $deal : null;
    }

    public function findByExternalId(string $externalId): ?Deal
    {
        /** @var Deal|null $deal */
        $deal = $this->repository()
            ->select()
            ->where('external_id', trim($externalId))
            ->fetchOne();

        return $deal;
    }

    public function findAll(array $filters = [], bool $includeDeleted = false): array
    {
        $select = $this->criteriaSelect($filters, $includeDeleted);

        if ($select === null) {
            return [];
        }

        /** @var list<Deal> $deals */
        $deals = iterator_to_array($select->orderBy('id', 'ASC')->fetchAll(), false);

        return $deals;
    }

    public function findPage(
        PaginationParams $params,
        ?int $pipelineId = null,
        ?int $stageId = null,
        ?int $typeId = null,
        ?int $tagId = null,
        ?int $responsibleId = null,
        ?int $counterpartyId = null,
        ?DealStatus $status = null,
        ?string $search = null,
        bool $includeDeleted = false,
        ?int $legalEntityId = null,
        ?DateTimeImmutable $updatedFrom = null,
        ?int $contactId = null,
    ): PaginatedResult {
        $select = $this->criteriaSelect(
            [
                'pipelineId' => $pipelineId,
                'stageId' => $stageId,
                'typeId' => $typeId,
                'tagId' => $tagId,
                'responsibleId' => $responsibleId,
                'counterpartyId' => $counterpartyId,
                'status' => $status,
                'search' => $search,
                'legalEntityId' => $legalEntityId,
                'updatedFrom' => $updatedFrom,
                'contactId' => $contactId,
            ],
            $includeDeleted,
        );

        if ($select === null) {
            /** @var PaginatedResult<Deal> $empty */
            $empty = PaginatedResult::empty($params->page, $params->perPage);

            return $empty;
        }

        return $this->paginate($select, ['id' => 'ASC'], $params);
    }

    public function findByPipeline(
        int $pipelineId,
        bool $includeDeleted = false,
        ?int $legalEntityId = null,
        ?int $responsibleId = null,
        ?DateTimeImmutable $updatedFrom = null,
    ): array {
        $select = $this->criteriaSelect(
            [
                'pipelineId' => $pipelineId,
                'legalEntityId' => $legalEntityId,
                'responsibleId' => $responsibleId,
                'updatedFrom' => $updatedFrom,
            ],
            $includeDeleted,
        );

        if ($select === null) {
            return [];
        }

        /** @var list<Deal> $deals */
        $deals = iterator_to_array($select->orderBy('id', 'ASC')->fetchAll(), false);

        return $deals;
    }

    public function findByStage(int $stageId, bool $includeDeleted = false): array
    {
        $select = $this->repository()
            ->select()
            ->where('stage_id', $stageId);

        if (!$includeDeleted) {
            $select->andWhere('deleted_at', null);
        }

        /** @var list<Deal> $deals */
        $deals = iterator_to_array($select->orderBy('id', 'ASC')->fetchAll(), false);

        return $deals;
    }

    public function findByStageForUpdate(int $stageId): array
    {
        /** @var list<Deal> $deals */
        $deals = iterator_to_array(
            $this->repository()
                ->select()
                ->where('stage_id', $stageId)
                ->andWhere('deleted_at', null)
                ->orderBy('id', 'ASC')
                ->forUpdate()
                ->fetchAll(),
            false,
        );

        return $deals;
    }

    public function findByCounterparty(int $counterpartyId): array
    {
        /** @var list<Deal> $deals */
        $deals = iterator_to_array(
            $this->repository()
                ->select()
                ->where('counterparty_id', $counterpartyId)
                ->andWhere('deleted_at', null)
                ->orderBy('id', 'ASC')
                ->fetchAll(),
            false,
        );

        return $deals;
    }

    public function findByContactId(int $contactId): array
    {
        /** @var list<Deal> $deals */
        $deals = iterator_to_array(
            $this->repository()
                ->select()
                ->where('contact_id', $contactId)
                ->andWhere('deleted_at', null)
                ->orderBy('id', 'ASC')
                ->fetchAll(),
            false,
        );

        return $deals;
    }

    public function findOpenForAutomation(?int $pipelineId = null): array
    {
        $select = $this->repository()
            ->select()
            ->where('status', DealStatus::Open->value)
            ->andWhere('automation_paused', false)
            ->andWhere('deleted_at', null);

        if ($pipelineId !== null) {
            $select->andWhere('pipeline_id', $pipelineId);
        }

        /** @var list<Deal> $deals */
        $deals = iterator_to_array($select->orderBy('id', 'ASC')->fetchAll(), false);

        return $deals;
    }

    public function findWonForResponsibleInPeriod(
        int $responsibleId,
        DateTimeImmutable $from,
        DateTimeImmutable $to,
    ): array {
        /** @var list<Deal> $deals */
        $deals = iterator_to_array(
            $this->repository()
                ->select()
                ->where('responsible_id', $responsibleId)
                ->andWhere('status', DealStatus::Won->value)
                ->andWhere('deleted_at', null)
                ->andWhere('closed_at', '>=', $from)
                ->andWhere('closed_at', '<=', $to)
                ->orderBy('closed_at', 'ASC')
                ->orderBy('id', 'ASC')
                ->fetchAll(),
            false,
        );

        return $deals;
    }

    public function existsByExternalId(string $externalId, ?int $exceptId = null): bool
    {
        $select = $this->repository()
            ->select()
            ->where('external_id', trim($externalId));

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

    public function countByStage(int $stageId): int
    {
        return $this->repository()
            ->select()
            ->where('stage_id', $stageId)
            ->count();
    }

    public function countByType(int $typeId): int
    {
        return $this->repository()
            ->select()
            ->where('type_id', $typeId)
            ->count();
    }

    public function countByTag(int $tagId): int
    {
        return $this->database
            ->select()
            ->from('deal_tag_links')
            ->where('tag_id', $tagId)
            ->count();
    }

    public function countByStages(array $stageIds): array
    {
        if ($stageIds === []) {
            return [];
        }

        $params = [];
        $placeholders = [];

        foreach ($stageIds as $index => $stageId) {
            $key = 'stageId' . $index;
            $placeholders[] = ':' . $key;
            $params[$key] = $stageId;
        }

        $sql = 'SELECT stage_id, COUNT(*)::int AS count '
            . 'FROM deals '
            . 'WHERE deleted_at IS NULL '
            . 'AND stage_id IN (' . implode(', ', $placeholders) . ') '
            . 'GROUP BY stage_id';

        /** @var list<array{stage_id: int|string, count: int|string}> $rows */
        $rows = $this->database->query($sql, $params)->fetchAll();

        $result = [];
        foreach ($rows as $row) {
            $result[(int) $row['stage_id']] = (int) $row['count'];
        }

        return $result;
    }

    public function aggregateKanbanTotals(
        int $pipelineId,
        ?int $legalEntityId = null,
        ?int $responsibleId = null,
        ?DateTimeImmutable $updatedFrom = null,
    ): array {
        $sql = 'SELECT stage_id, currency, SUM(amount)::bigint AS amount, COUNT(*)::int AS count '
            . 'FROM deals '
            . 'WHERE pipeline_id = :pipelineId AND deleted_at IS NULL ';
        $params = ['pipelineId' => $pipelineId];
        if ($legalEntityId !== null) {
            $sql .= 'AND (legal_entity_id = :legalEntityId OR legal_entity_id IS NULL) ';
            $params['legalEntityId'] = $legalEntityId;
        }
        if ($responsibleId !== null) {
            $sql .= 'AND responsible_id = :responsibleId ';
            $params['responsibleId'] = $responsibleId;
        }
        if ($updatedFrom !== null) {
            $sql .= 'AND updated_at >= :updatedFrom ';
            $params['updatedFrom'] = $updatedFrom->format('Y-m-d H:i:s');
        }
        $sql .= 'GROUP BY stage_id, currency ORDER BY stage_id ASC, currency ASC';

        /** @var list<array{
         *     stage_id: int|string,
         *     currency: string,
         *     amount: int|string,
         *     count: int|string
         * }> $rows
         */
        $rows = $this->database->query($sql, $params)->fetchAll();

        $totals = [];
        foreach ($rows as $row) {
            $totals[] = new DealStageTotals(
                (int) $row['stage_id'],
                $row['currency'],
                (int) $row['amount'],
                (int) $row['count'],
            );
        }

        return $totals;
    }

    public function save(Deal $deal): void
    {
        $this->persist($deal);
    }

    public function delete(Deal $deal): void
    {
        $deal->markDeleted();
        $this->persist($deal);
    }

    /**
     * @param array{
     *     pipelineId?: int|null,
     *     stageId?: int|null,
     *     typeId?: int|null,
     *     tagId?: int|null,
     *     responsibleId?: int|null,
     *     counterpartyId?: int|null,
     *     legalEntityId?: int|null,
     *     contactId?: int|null,
     *     status?: DealStatus|null,
     *     search?: string|null,
     *     createdFrom?: DateTimeImmutable|null,
     *     createdTo?: DateTimeImmutable|null,
     *     updatedFrom?: DateTimeImmutable|null
     * } $filters
     *
     * @return Select<Deal>|null
     */
    private function criteriaSelect(array $filters, bool $includeDeleted): ?Select
    {
        /** @var Select<Deal> $select */
        $select = $this->repository()->select();

        if (!$includeDeleted) {
            $select->andWhere('deleted_at', null);
        }

        $tagId = $filters['tagId'] ?? null;
        if ($tagId !== null) {
            $dealIds = $this->dealIdsByTag($tagId);
            if ($dealIds === []) {
                return null;
            }

            $select->andWhere('id', 'IN', $dealIds);
        }

        $pipelineId = $filters['pipelineId'] ?? null;
        if ($pipelineId !== null) {
            $select->andWhere('pipeline_id', $pipelineId);
        }

        $stageId = $filters['stageId'] ?? null;
        if ($stageId !== null) {
            $select->andWhere('stage_id', $stageId);
        }

        $typeId = $filters['typeId'] ?? null;
        if ($typeId !== null) {
            $select->andWhere('type_id', $typeId);
        }

        $responsibleId = $filters['responsibleId'] ?? null;
        if ($responsibleId !== null) {
            $select->andWhere('responsible_id', $responsibleId);
        }

        $counterpartyId = $filters['counterpartyId'] ?? null;
        if ($counterpartyId !== null) {
            $select->andWhere('counterparty_id', $counterpartyId);
        }

        // Основной контакт сделки — тот же `deals.contact_id`, который считает
        // лента контакта (`findByContactId`); `deal_contacts` здесь не участвует.
        $contactId = $filters['contactId'] ?? null;
        if ($contactId !== null) {
            $select->andWhere('contact_id', $contactId);
        }

        $legalEntityId = $filters['legalEntityId'] ?? null;
        if ($legalEntityId !== null) {
            $select->andWhere(static function (QueryBuilder $q) use ($legalEntityId): void {
                $q->where('legal_entity_id', $legalEntityId)->orWhere('legal_entity_id', null);
            });
        }

        $status = $filters['status'] ?? null;
        if ($status instanceof DealStatus) {
            $select->andWhere('status', $status->value);
        }

        $createdFrom = $filters['createdFrom'] ?? null;
        if ($createdFrom instanceof DateTimeImmutable) {
            $select->andWhere('created_at', '>=', $createdFrom->setTime(0, 0, 0));
        }

        $createdTo = $filters['createdTo'] ?? null;
        if ($createdTo instanceof DateTimeImmutable) {
            $select->andWhere('created_at', '<=', $createdTo->setTime(23, 59, 59));
        }

        $updatedFrom = $filters['updatedFrom'] ?? null;
        if ($updatedFrom instanceof DateTimeImmutable) {
            $select->andWhere('updated_at', '>=', $updatedFrom);
        }

        $search = isset($filters['search']) ? trim($filters['search']) : '';
        if ($search !== '') {
            $needle = '%' . $search . '%';
            $select->andWhere(static function (QueryBuilder $query) use ($needle): void {
                $query
                    ->where('title', 'LIKE', $needle)
                    ->orWhere('description', 'LIKE', $needle);
            });
        }

        return $select;
    }

    /**
     * @return list<int>
     */
    private function dealIdsByTag(int $tagId): array
    {
        /** @var list<array{deal_id: int|string}> $rows */
        $rows = $this->database
            ->select('deal_id')
            ->from('deal_tag_links')
            ->where('tag_id', $tagId)
            ->fetchAll();

        $ids = [];
        foreach ($rows as $row) {
            $ids[] = (int) $row['deal_id'];
        }

        return $ids;
    }
}
