<?php

declare(strict_types=1);

namespace App\Module\Tax\Infrastructure\Repository;

use App\Module\Tax\Domain\Entity\TaxObligation;
use App\Module\Tax\Domain\Enum\TaxObligationKind;
use App\Module\Tax\Domain\Enum\TaxObligationStatus;
use App\Module\Tax\Domain\Repository\TaxObligationRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use DateTimeImmutable;

final class CycleTaxObligationRepository extends AbstractCycleRepository implements TaxObligationRepositoryInterface
{
    protected function entityClass(): string
    {
        return TaxObligation::class;
    }

    public function findById(int $id): ?TaxObligation
    {
        /** @var TaxObligation|null $item */
        $item = $this->repository()->select()->where('id', $id)->fetchOne();

        return $item;
    }

    public function findExisting(?int $profileId, TaxObligationKind $kind, DateTimeImmutable $start, DateTimeImmutable $end, DateTimeImmutable $due): ?TaxObligation
    {
        $select = $this->repository()->select()
            ->where('kind', $kind->value)
            ->where('periodStart', $start->format('Y-m-d'))
            ->where('periodEnd', $end->format('Y-m-d'))
            ->where('dueDate', $due->format('Y-m-d'));
        $select = $profileId === null ? $select->where('taxProfileId', null) : $select->where('taxProfileId', $profileId);
        /** @var TaxObligation|null $item */
        $item = $select->fetchOne();

        return $item;
    }

    public function existsByProfileId(int $profileId): bool
    {
        return $this->repository()->select()
            ->where('tax_profile_id', $profileId)
            ->limit(1)
            ->fetchOne() instanceof TaxObligation;
    }

    public function save(TaxObligation $obligation): void
    {
        $this->persist($obligation);
    }

    public function delete(TaxObligation $obligation): void
    {
        $this->deleteEntity($obligation);
    }

    public function findForYear(int $year, ?TaxObligationStatus $status = null): array
    {
        $select = $this->repository()
            ->select()
            ->where('dueDate', '>=', sprintf('%d-01-01', $year))
            ->where('dueDate', '<=', sprintf('%d-12-31', $year));
        if ($status !== null) {
            $select = $select->where('status', $status->value);
        }
        /** @var list<TaxObligation> $items */
        $items = iterator_to_array($select->orderBy('dueDate', 'ASC')->orderBy('id', 'ASC')->fetchAll(), false);

        return $items;
    }

    public function findUpcoming(DateTimeImmutable $asOf, int $days): array
    {
        /** @var list<TaxObligation> $items */
        $items = iterator_to_array(
            $this->repository()->select()
                ->where('dueDate', '>=', $asOf->format('Y-m-d'))
                ->where('dueDate', '<=', $asOf->modify('+' . $days . ' days')->format('Y-m-d'))
                ->where('status', 'in', [TaxObligationStatus::Planned->value, TaxObligationStatus::Overdue->value])
                ->orderBy('dueDate', 'ASC')
                ->orderBy('id', 'ASC')
                ->fetchAll(),
            false,
        );

        return $items;
    }

    public function findPlannedOverdue(DateTimeImmutable $asOf): array
    {
        /** @var list<TaxObligation> $items */
        $items = iterator_to_array(
            $this->repository()->select()
                ->where('status', TaxObligationStatus::Planned->value)
                ->where('dueDate', '<', $asOf->format('Y-m-d'))
                ->orderBy('dueDate', 'ASC')
                ->fetchAll(),
            false,
        );

        return $items;
    }
}
