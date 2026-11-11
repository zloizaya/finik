<?php

declare(strict_types=1);

namespace App\Module\Accounting\Application\Service;

use App\Module\Accounting\Domain\Entity\AccountingPeriod;
use App\Module\Accounting\Domain\Enum\EntryStatus;
use App\Module\Accounting\Domain\Exception\AccountingConflictException;
use App\Module\Accounting\Domain\Exception\AccountingNotFoundException;
use App\Module\Accounting\Domain\Repository\AccountingEntryRepositoryInterface;
use App\Module\Accounting\Domain\Repository\AccountingPeriodRepositoryInterface;
use App\Module\Accounting\Domain\Service\AccountingPeriodServiceInterface;
use App\Module\Audit\Domain\Enum\AuditAction;
use App\Module\Audit\Domain\Service\AuditServiceInterface;
use App\Shared\Api\Pagination\PaginationParams;
use DateTimeImmutable;

use function preg_match;
use function trim;

/**
 * Закрытие/открытие учётных периодов.
 *
 * Закрыть период можно только когда в нём нет черновиков и `failed`-проводок:
 * иначе после закрытия они станут «вечными» и отчётность разойдётся.
 */
final class AccountingPeriodService implements AccountingPeriodServiceInterface
{
    private const ENTITY_TYPE = 'accounting_period';

    public function __construct(
        private readonly AccountingPeriodRepositoryInterface $periods,
        private readonly AccountingEntryRepositoryInterface $entries,
        private readonly AuditServiceInterface $auditService,
    ) {}

    public function findAll(): array
    {
        return $this->periods->findAll();
    }

    public function findById(int $id): AccountingPeriod
    {
        return $this->periods->findById($id) ?? throw AccountingNotFoundException::forPeriod($id);
    }

    public function findByPeriod(string $period): AccountingPeriod
    {
        $normalized = $this->normalizePeriod($period);

        return $this->periods->findByPeriod($normalized)
            ?? throw AccountingNotFoundException::forPeriodCode($normalized);
    }

    public function close(int $id, ?int $actorId = null): AccountingPeriod
    {
        $period = $this->findById($id);

        if ($period->isClosed()) {
            return $period;
        }

        $unposted = $this->countUnposted($period->getPeriod());
        if ($unposted > 0) {
            throw AccountingConflictException::periodHasUnpostedEntries($period->getPeriod(), $unposted);
        }

        $period->close($actorId);
        $this->periods->save($period);

        $this->auditService->log(
            self::ENTITY_TYPE,
            (string) $id,
            AuditAction::Update,
            $actorId,
            ['action' => 'close', 'period' => $period->getPeriod()],
        );

        return $period;
    }

    public function reopen(int $id, ?int $actorId = null): AccountingPeriod
    {
        $period = $this->findById($id);

        if (!$period->isClosed()) {
            return $period;
        }

        $period->reopen();
        $this->periods->save($period);

        $this->auditService->log(
            self::ENTITY_TYPE,
            (string) $id,
            AuditAction::Update,
            $actorId,
            ['action' => 'reopen', 'period' => $period->getPeriod()],
        );

        return $period;
    }

    public function assertOpen(DateTimeImmutable $date): void
    {
        $period = $this->periods->findByPeriod($date->format('Y-m'));

        if ($period !== null && $period->isClosed()) {
            throw AccountingConflictException::periodClosed($period->getPeriod());
        }
    }

    private function countUnposted(string $period): int
    {
        $from = new DateTimeImmutable($period . '-01 00:00:00');
        $to = $from->modify('last day of this month')->setTime(23, 59, 59);
        $params = new PaginationParams(1, 1);

        $drafts = $this->entries->findPage($params, $from, $to, EntryStatus::Draft)->getTotal();
        $failed = $this->entries->findPage($params, $from, $to, EntryStatus::Failed)->getTotal();

        return $drafts + $failed;
    }

    private function normalizePeriod(string $period): string
    {
        $normalized = trim($period);
        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $normalized) !== 1) {
            throw AccountingNotFoundException::forPeriodCode($normalized);
        }

        return $normalized;
    }
}
