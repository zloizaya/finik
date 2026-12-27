<?php

declare(strict_types=1);

namespace App\Tests\Unit\Deal\Support;

use App\Module\Deal\Domain\Entity\Deal;
use App\Module\Deal\Domain\Enum\DealStatus;
use App\Module\Deal\Domain\Repository\DealRepositoryInterface;
use App\Module\Deal\Domain\ValueObject\DealStageTotals;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use DateTimeImmutable;
use ReflectionProperty;

use function array_filter;
use function array_slice;
use function array_values;
use function count;
use function in_array;
use function is_string;
use function mb_stripos;
use function usort;

final class InMemoryDealRepository implements DealRepositoryInterface
{
    /** @var array<int, Deal> */
    public array $items = [];

    private int $nextId = 1;

    public function __construct(private readonly ?InMemoryDealTagLinkRepository $tagLinks = null)
    {
    }

    public function findById(int $id): ?Deal
    {
        $deal = $this->items[$id] ?? null;

        return $deal !== null && !$deal->isDeleted() ? $deal : null;
    }

    public function findByIdForUpdate(int $id): ?Deal
    {
        return $this->findById($id);
    }

    public function findWithDeleted(int $id): ?Deal
    {
        return $this->items[$id] ?? null;
    }

    public function findByExternalId(string $externalId): ?Deal
    {
        foreach ($this->items as $deal) {
            if ($deal->getExternalId() === $externalId) {
                return $deal;
            }
        }

        return null;
    }

    public function findAll(array $filters = [], bool $includeDeleted = false): array
    {
        $items = array_values(array_filter(
            $this->items,
            fn (Deal $deal): bool => $this->matches($deal, $filters, $includeDeleted),
        ));

        usort($items, static fn (Deal $left, Deal $right): int => $left->getId() <=> $right->getId());

        return $items;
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
        ?\DateTimeImmutable $updatedFrom = null,
        ?int $contactId = null,
    ): PaginatedResult {
        $items = $this->findAll([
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
        ], $includeDeleted);

        return new PaginatedResult(
            array_slice($items, $params->offset(), $params->perPage),
            count($items),
            $params->page,
            $params->perPage,
        );
    }

    public function findByPipeline(
        int $pipelineId,
        bool $includeDeleted = false,
        ?int $legalEntityId = null,
        ?int $responsibleId = null,
        ?\DateTimeImmutable $updatedFrom = null,
    ): array {
        return $this->findAll([
            'pipelineId' => $pipelineId,
            'legalEntityId' => $legalEntityId,
            'responsibleId' => $responsibleId,
            'updatedFrom' => $updatedFrom,
        ], $includeDeleted);
    }

    public function findByStage(int $stageId, bool $includeDeleted = false): array
    {
        return $this->findAll(['stageId' => $stageId], $includeDeleted);
    }

    public function findByStageForUpdate(int $stageId): array
    {
        return $this->findByStage($stageId);
    }

    public function findByCounterparty(int $counterpartyId): array
    {
        return $this->findAll(['counterpartyId' => $counterpartyId]);
    }

    public function findByContactId(int $contactId): array
    {
        return array_values(array_filter(
            $this->items,
            static fn (Deal $deal): bool => !$deal->isDeleted() && $deal->getContactId() === $contactId,
        ));
    }

    public function findOpenForAutomation(?int $pipelineId = null): array
    {
        $items = array_values(array_filter(
            $this->items,
            static fn (Deal $deal): bool => !$deal->isDeleted()
                && !$deal->isAutomationPaused()
                && $deal->getStatus() === DealStatus::Open
                && ($pipelineId === null || $deal->getPipelineId() === $pipelineId),
        ));

        usort($items, static fn (Deal $left, Deal $right): int => $left->getId() <=> $right->getId());

        return $items;
    }

    public function findWonForResponsibleInPeriod(
        int $responsibleId,
        DateTimeImmutable $from,
        DateTimeImmutable $to,
    ): array {
        $items = array_values(array_filter(
            $this->items,
            static function (Deal $deal) use ($responsibleId, $from, $to): bool {
                if ($deal->isDeleted()
                    || $deal->getResponsibleId() !== $responsibleId
                    || $deal->getStatus() !== DealStatus::Won
                ) {
                    return false;
                }
                $closedAt = $deal->getClosedAt();

                return $closedAt !== null && $closedAt >= $from && $closedAt <= $to;
            },
        ));
        usort(
            $items,
            static fn (Deal $left, Deal $right): int => [$left->getClosedAt(), $left->getId()]
                <=> [$right->getClosedAt(), $right->getId()],
        );

        return $items;
    }

    public function existsByExternalId(string $externalId, ?int $exceptId = null): bool
    {
        foreach ($this->items as $deal) {
            if ($deal->getExternalId() === $externalId && $deal->getId() !== $exceptId) {
                return true;
            }
        }

        return false;
    }

    public function countByPipeline(int $pipelineId): int
    {
        return count(array_filter(
            $this->items,
            static fn (Deal $deal): bool => $deal->getPipelineId() === $pipelineId,
        ));
    }

    public function countByStage(int $stageId): int
    {
        return count(array_filter(
            $this->items,
            static fn (Deal $deal): bool => $deal->getStageId() === $stageId,
        ));
    }

    public function countByType(int $typeId): int
    {
        return count(array_filter(
            $this->items,
            static fn (Deal $deal): bool => $deal->getTypeId() === $typeId,
        ));
    }

    public function countByTag(int $tagId): int
    {
        $count = 0;
        foreach ($this->items as $deal) {
            $id = $deal->getId();
            if ($id !== null && $this->tagLinks?->findTagIdsByDeal($id) !== null
                && in_array($tagId, $this->tagLinks->findTagIdsByDeal($id), true)
            ) {
                $count++;
            }
        }

        return $count;
    }

    public function countByStages(array $stageIds): array
    {
        $result = [];
        foreach ($stageIds as $stageId) {
            $result[$stageId] = 0;
        }
        foreach ($this->items as $deal) {
            if ($deal->isDeleted()) {
                continue;
            }
            $stageId = $deal->getStageId();
            if (isset($result[$stageId])) {
                $result[$stageId]++;
            }
        }

        return $result;
    }

    public function aggregateKanbanTotals(
        int $pipelineId,
        ?int $legalEntityId = null,
        ?int $responsibleId = null,
        ?\DateTimeImmutable $updatedFrom = null,
    ): array {
        $groups = [];
        foreach ($this->items as $deal) {
            if ($deal->isDeleted() || $deal->getPipelineId() !== $pipelineId) {
                continue;
            }
            if ($responsibleId !== null && $deal->getResponsibleId() !== $responsibleId) {
                continue;
            }
            if ($updatedFrom !== null
                && ($deal->getUpdatedAt() === null || $deal->getUpdatedAt() < $updatedFrom)
            ) {
                continue;
            }
            $key = $deal->getStageId() . ':' . $deal->getCurrency();
            $groups[$key] ??= ['stageId' => $deal->getStageId(), 'currency' => $deal->getCurrency(), 'amount' => 0, 'count' => 0];
            $groups[$key]['amount'] += $deal->getAmount();
            $groups[$key]['count']++;
        }

        $totals = [];
        foreach ($groups as $group) {
            $totals[] = new DealStageTotals(
                $group['stageId'],
                $group['currency'],
                $group['amount'],
                $group['count'],
            );
        }

        return $totals;
    }

    public function save(Deal $deal): void
    {
        if ($deal->getId() === null) {
            $property = new ReflectionProperty(Deal::class, 'id');
            $property->setValue($deal, $this->nextId++);
        }

        $id = $deal->getId();
        if ($id !== null) {
            $this->items[$id] = $deal;
        }
    }

    public function delete(Deal $deal): void
    {
        $deal->markDeleted();
    }

    /**
     * @param array<string, mixed> $filters
     */
    private function matches(Deal $deal, array $filters, bool $includeDeleted): bool
    {
        if (!$includeDeleted && $deal->isDeleted()) {
            return false;
        }

        if (($filters['pipelineId'] ?? null) !== null && $deal->getPipelineId() !== (int) $filters['pipelineId']) {
            return false;
        }
        if (($filters['stageId'] ?? null) !== null && $deal->getStageId() !== (int) $filters['stageId']) {
            return false;
        }
        if (($filters['typeId'] ?? null) !== null && $deal->getTypeId() !== (int) $filters['typeId']) {
            return false;
        }
        if (($filters['tagId'] ?? null) !== null) {
            $id = $deal->getId();
            if ($id === null || $this->tagLinks === null
                || !in_array((int) $filters['tagId'], $this->tagLinks->findTagIdsByDeal($id), true)
            ) {
                return false;
            }
        }
        if (($filters['responsibleId'] ?? null) !== null && $deal->getResponsibleId() !== (int) $filters['responsibleId']) {
            return false;
        }
        if (($filters['counterpartyId'] ?? null) !== null && $deal->getCounterpartyId() !== (int) $filters['counterpartyId']) {
            return false;
        }
        if (($filters['contactId'] ?? null) !== null && $deal->getContactId() !== (int) $filters['contactId']) {
            return false;
        }
        if (($filters['status'] ?? null) instanceof DealStatus && $deal->getStatus() !== $filters['status']) {
            return false;
        }

        $createdFrom = $filters['createdFrom'] ?? null;
        if ($createdFrom instanceof \DateTimeImmutable && $deal->getCreatedAt() < $createdFrom) {
            return false;
        }

        $createdTo = $filters['createdTo'] ?? null;
        if ($createdTo instanceof \DateTimeImmutable && $deal->getCreatedAt() > $createdTo->setTime(23, 59, 59)) {
            return false;
        }

        $updatedFrom = $filters['updatedFrom'] ?? null;
        if ($updatedFrom instanceof \DateTimeImmutable
            && ($deal->getUpdatedAt() === null || $deal->getUpdatedAt() < $updatedFrom)
        ) {
            return false;
        }

        $search = $filters['search'] ?? null;
        if (is_string($search) && $search !== '') {
            $title = mb_stripos($deal->getTitle(), $search);
            $description = $deal->getDescription() === null ? false : mb_stripos($deal->getDescription(), $search);
            if ($title === false && $description === false) {
                return false;
            }
        }

        return true;
    }
}
