<?php

declare(strict_types=1);

namespace App\Module\Tax\Application\Service;

use App\Module\Audit\Domain\Enum\AuditAction;
use App\Module\Audit\Domain\Service\AuditServiceInterface;
use App\Module\Tax\Domain\Entity\TaxCalendarRule;
use App\Module\Tax\Domain\Entity\TaxObligation;
use App\Module\Tax\Domain\Entity\TaxProfile;
use App\Module\Tax\Domain\Enum\TaxObligationKind;
use App\Module\Tax\Domain\Enum\TaxObligationStatus;
use App\Module\Tax\Domain\Enum\TaxPeriodicity;
use App\Shared\Domain\Tax\TaxRegime;
use App\Module\Tax\Domain\Exception\TaxObligationConflictException;
use App\Module\Tax\Domain\Exception\TaxObligationNotFoundException;
use App\Module\Tax\Domain\Exception\TaxObligationValidationException;
use App\Module\Tax\Domain\Repository\TaxCalendarRuleRepositoryInterface;
use App\Module\Tax\Domain\Repository\TaxObligationRepositoryInterface;
use App\Module\Tax\Domain\Repository\TaxProfileRepositoryInterface;
use App\Module\Tax\Domain\Service\TaxCalendarServiceInterface;
use App\Module\Transaction\Domain\Repository\TransactionRepositoryInterface;
use App\Module\Wallet\Domain\Repository\WalletRepositoryInterface;
use App\Shared\Event\BusinessEvent;
use DateTimeImmutable;
use Psr\EventDispatcher\EventDispatcherInterface;

use function is_array;
use function is_int;
use function is_string;
use function sprintf;

final readonly class TaxCalendarService implements TaxCalendarServiceInterface
{
    public function __construct(
        private TaxObligationRepositoryInterface $obligations,
        private TaxCalendarRuleRepositoryInterface $rules,
        private TaxProfileRepositoryInterface $profiles,
        private TaxServiceInterface $taxService,
        private TransactionRepositoryInterface $transactions,
        private WalletRepositoryInterface $walletRepository,
        private AuditServiceInterface $audit,
        private EventDispatcherInterface $events,
    ) {
    }

    public function generateForYear(int $year, ?int $profileId = null): array
    {
        $hasActiveProfiles = $profileId !== null || $this->profiles->findAllActive() !== [];
        $profiles = $this->profilesForGeneration($profileId);
        $created = 0;
        $skipped = 0;
        $hadRules = false;
        foreach ($profiles as $profile) {
            foreach ($this->rules->findByRegime($profile['regime']) as $rule) {
                $hadRules = true;
                foreach ($this->periods($rule, $year) as [$start, $end, $due]) {
                    if ($profile['periodStart'] !== null && $start < $profile['periodStart']) {
                        continue;
                    }
                    if ($profile['periodEnd'] !== null && $end > $profile['periodEnd']) {
                        continue;
                    }
                    if ($this->obligations->findExisting($profile['id'], $rule->getKind(), $start, $end, $due) !== null) {
                        $skipped++;
                        continue;
                    }
                    $amount = null;
                    if ($profile['legalEntityId'] !== null) {
                        $calculation = $this->taxService->calculate($start->format('Y-m-d'), $end->format('Y-m-d'), $profile['legalEntityId']);
                        $amount = (int) ($calculation['taxAmount'] ?? 0);
                    }
                    $this->obligations->save(new TaxObligation(
                        $rule->getKind(), $start, $end, $due, $amount, $profile['id'], $rule->getNote(),
                    ));
                    $created++;
                }
            }
        }

        $reason = null;
        if ($created === 0 && $skipped === 0) {
            if (!$hasActiveProfiles) {
                $reason = 'no_active_profiles';
            } elseif (!$hadRules) {
                $reason = 'no_active_rules';
            }
        }

        return ['year' => $year, 'created' => $created, 'skipped' => $skipped, 'reason' => $reason];
    }

    public function list(int $year, array $filters = []): array
    {
        $status = isset($filters['status']) && is_string($filters['status']) && $filters['status'] !== ''
            ? TaxObligationStatus::tryFrom($filters['status'])
            : null;
        $items = $this->obligations->findForYear($year, $status);
        $upcoming = array_map(
            static fn (TaxObligation $item): array => self::present($item),
            $this->obligations->findUpcoming(new DateTimeImmutable('today'), 30),
        );
        $dueDates = [];
        foreach ($items as $item) {
            $dueDates[$item->getDueDate()->format('Y-m-d')] = true;
        }

        return [
            'year' => $year,
            'dueDates' => array_keys($dueDates),
            'obligations' => array_map(self::present(...), $items),
            'total' => count($items),
            'upcoming' => $upcoming,
        ];
    }

    public function upcoming(int $days = 30, ?DateTimeImmutable $asOf = null): array
    {
        return $this->obligations->findUpcoming($asOf ?? new DateTimeImmutable('today'), max(1, $days));
    }

    public function findById(int $id): TaxObligation
    {
        return $this->find($id);
    }

    public function create(array $data, ?int $actorId = null): TaxObligation
    {
        $kind = TaxObligationKind::tryFrom((string) ($data['kind'] ?? ''));
        if ($kind === null) {
            throw TaxObligationValidationException::invalidField('kind');
        }
        $start = $this->date($data['period_start'] ?? null, 'period_start');
        $end = $this->date($data['period_end'] ?? null, 'period_end');
        $due = $this->date($data['due_date'] ?? null, 'due_date');
        $profileId = isset($data['tax_profile_id']) && $data['tax_profile_id'] !== '' ? (int) $data['tax_profile_id'] : null;
        if ($this->obligations->findExisting($profileId, $kind, $start, $end, $due) !== null) {
            throw TaxObligationConflictException::alreadyExists();
        }
        $obligation = new TaxObligation(
            $kind,
            $start,
            $end,
            $due,
            isset($data['amount']) && $data['amount'] !== '' ? (int) $data['amount'] : null,
            $profileId,
            isset($data['note']) && is_string($data['note']) ? $data['note'] : null,
        );
        $this->obligations->save($obligation);
        $this->audit('tax.obligation.create', $obligation, $actorId);

        return $obligation;
    }

    public function update(int $id, array $data, ?int $actorId = null): TaxObligation
    {
        $obligation = $this->find($id);
        if ($obligation->getStatus() !== TaxObligationStatus::Planned) {
            throw TaxObligationConflictException::notPlanned($id);
        }
        if (array_key_exists('amount', $data)) {
            $obligation->changeAmount($data['amount'] === null || $data['amount'] === '' ? null : (int) $data['amount']);
        }
        if (array_key_exists('note', $data)) {
            $obligation->changeNote(is_string($data['note']) ? $data['note'] : null);
        }
        $this->obligations->save($obligation);
        $this->audit('tax.obligation.update', $obligation, $actorId);

        return $obligation;
    }

    public function delete(int $id, ?int $actorId = null): void
    {
        $obligation = $this->find($id);
        $this->obligations->delete($obligation);
        $this->audit->log('tax_obligation', (string) $id, AuditAction::Delete, $actorId);
    }

    public function markPaid(int $id, ?int $transactionId = null, ?string $paidAt = null, ?int $actorId = null): TaxObligation
    {
        $obligation = $this->find($id);
        if ($obligation->getStatus() === TaxObligationStatus::Paid) {
            throw TaxObligationConflictException::alreadyPaid($id);
        }
        $transaction = $transactionId === null ? null : $this->transactions->findById($transactionId);
        if ($transactionId === null || $transaction === null || $transaction->getType() !== 'expense' || ($this->walletRepository->findById($transaction->getWalletId())?->getCurrency() ?? '') !== 'RUB') {
            throw TaxObligationValidationException::invalidTransaction();
        }
        $obligation->markPaid($transactionId, $paidAt === null ? new DateTimeImmutable('today') : $this->date($paidAt, 'paid_at'));
        $this->obligations->save($obligation);
        $this->audit('tax.obligation.pay', $obligation, $actorId);

        return $obligation;
    }

    public function cancel(int $id, ?int $actorId = null): TaxObligation
    {
        $obligation = $this->find($id);
        if ($obligation->getStatus() === TaxObligationStatus::Paid) {
            throw TaxObligationConflictException::paidCannotBeCancelled($id);
        }
        $obligation->cancel();
        $this->obligations->save($obligation);
        $this->audit('tax.obligation.cancel', $obligation, $actorId);

        return $obligation;
    }

    public function overdueDetection(?DateTimeImmutable $asOf = null): int
    {
        $asOf ??= new DateTimeImmutable('today');
        $count = 0;
        foreach ($this->obligations->findPlannedOverdue($asOf) as $obligation) {
            $obligation->markOverdue();
            $this->obligations->save($obligation);
            $this->events->dispatch(new BusinessEvent(
                'tax.obligation_overdue',
                [
                    'taxId' => $obligation->getId(),
                    'kind' => $obligation->getKind()->value,
                    'dueDate' => $obligation->getDueDate()->format('Y-m-d'),
                ],
                'tax:' . (string) $obligation->getId(),
            ));
            $count++;
        }

        return $count;
    }

    public function rules(): array
    {
        return $this->rules->findAll();
    }

    public function updateRule(int $id, array $data): TaxCalendarRule
    {
        $rule = $this->rules->findById($id) ?? throw TaxObligationNotFoundException::forId($id);
        $rule->change(
            isset($data['due_month_offset']) ? (int) $data['due_month_offset'] : $rule->getDueMonthOffset(),
            isset($data['due_day']) ? (int) $data['due_day'] : $rule->getDueDay(),
            array_key_exists('is_active', $data) ? (bool) $data['is_active'] : $rule->isActive(),
        );
        $this->rules->save($rule);

        return $rule;
    }

    private function find(int $id): TaxObligation
    {
        return $this->obligations->findById($id) ?? throw TaxObligationNotFoundException::forId($id);
    }

    /** @return list<array{id: ?int, regime: TaxRegime, legalEntityId: ?int, periodStart: ?DateTimeImmutable, periodEnd: ?DateTimeImmutable}> */
    private function profilesForGeneration(?int $profileId): array
    {
        if ($profileId !== null) {
            $profile = $this->profiles->findById($profileId) ?? throw TaxObligationNotFoundException::forId($profileId);
            return [[
                'id' => $profile->getId(),
                'regime' => $profile->getRegime(),
                'legalEntityId' => $profile->getLegalEntityId(),
                'periodStart' => $profile->getPeriodStart(),
                'periodEnd' => $profile->getPeriodEnd(),
            ]];
        }
        $profiles = $this->profiles->findAllActive();
        if ($profiles === []) {
            return [[
                'id' => null,
                'regime' => TaxRegime::USN_INCOME,
                'legalEntityId' => null,
                'periodStart' => null,
                'periodEnd' => null,
            ]];
        }

        return array_values(array_map(static fn (TaxProfile $p): array => [
            'id' => $p->getId(),
            'regime' => $p->getRegime(),
            'legalEntityId' => $p->getLegalEntityId(),
            'periodStart' => $p->getPeriodStart(),
            'periodEnd' => $p->getPeriodEnd(),
        ], $profiles));
    }

    /** @return list<array{0: DateTimeImmutable, 1: DateTimeImmutable, 2: DateTimeImmutable}> */
    private function periods(TaxCalendarRule $rule, int $year): array
    {
        $result = [];
        if ($rule->getPeriodicity() === TaxPeriodicity::Monthly) {
            for ($month = 1; $month <= 12; $month++) {
                $start = new DateTimeImmutable(sprintf('%d-%02d-01', $year, $month));
                $end = $start->modify('last day of this month');
                $result[] = [$start, $end, $this->dueDate($end, $rule)];
            }
        } elseif ($rule->getPeriodicity() === TaxPeriodicity::Quarterly) {
            for ($quarter = 0; $quarter < 4; $quarter++) {
                $start = new DateTimeImmutable(sprintf('%d-%02d-01', $year, $quarter * 3 + 1));
                $end = $start->modify('+2 months')->modify('last day of this month');
                $result[] = [$start, $end, $this->dueDate($end, $rule)];
            }
        } else {
            $start = new DateTimeImmutable(sprintf('%d-01-01', $year));
            $end = new DateTimeImmutable(sprintf('%d-12-31', $year));
            $result[] = [$start, $end, $this->dueDate($end, $rule)];
        }

        return $result;
    }

    private function dueDate(DateTimeImmutable $periodEnd, TaxCalendarRule $rule): DateTimeImmutable
    {
        $date = $periodEnd->modify('first day of next month')->modify('+' . max(0, $rule->getDueMonthOffset() - 1) . ' months');
        $day = min((int) $date->format('t'), max(1, $rule->getDueDay()));

        return $date->setDate((int) $date->format('Y'), (int) $date->format('m'), $day);
    }

    private function date(mixed $value, string $field): DateTimeImmutable
    {
        if (!is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            throw TaxObligationValidationException::invalidField($field);
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if ($date === false) {
            throw TaxObligationValidationException::invalidField($field);
        }

        return $date;
    }

    private function audit(string $action, TaxObligation $obligation, ?int $actorId): void
    {
        $this->audit->log('tax_obligation', (string) $obligation->getId(), AuditAction::Update, $actorId, ['action' => $action]);
    }

    /** @return array<string, mixed> */
    private static function present(TaxObligation $item): array
    {
        return [
            'id' => $item->getId(),
            'taxProfileId' => $item->getTaxProfileId(),
            'kind' => $item->getKind()->value,
            'periodStart' => $item->getPeriodStart()->format('Y-m-d'),
            'periodEnd' => $item->getPeriodEnd()->format('Y-m-d'),
            'dueDate' => $item->getDueDate()->format('Y-m-d'),
            'amount' => $item->getAmount(),
            'status' => $item->getStatus()->value,
            'paidAt' => $item->getPaidAt()?->format(DATE_ATOM),
            'transactionId' => $item->getTransactionId(),
            'note' => $item->getNote(),
        ];
    }
}
