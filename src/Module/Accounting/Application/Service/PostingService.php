<?php

declare(strict_types=1);

namespace App\Module\Accounting\Application\Service;

use App\Module\Accounting\Domain\Entity\AccountingEntry;
use App\Module\Accounting\Domain\Entity\AccountingEntryLine;
use App\Module\Accounting\Domain\Entity\AccountingRule;
use App\Module\Accounting\Domain\Enum\AccountingEventType;
use App\Module\Accounting\Domain\Enum\EntryStatus;
use App\Module\Accounting\Domain\Exception\AccountingConflictException;
use App\Module\Accounting\Domain\Exception\AccountingNotFoundException;
use App\Module\Accounting\Domain\Exception\AccountingValidationException;
use App\Module\Accounting\Domain\Repository\AccountRepositoryInterface;
use App\Module\Accounting\Domain\Repository\AccountingEntryRepositoryInterface;
use App\Module\Accounting\Domain\Repository\AccountingPeriodRepositoryInterface;
use App\Module\Accounting\Domain\Repository\AccountingRuleRepositoryInterface;
use App\Module\Accounting\Domain\Service\PostingServiceInterface;
use App\Module\Accounting\Domain\ValueObject\PostingDraft;
use App\Module\Accounting\Domain\ValueObject\PostingLine;
use App\Module\Audit\Domain\Enum\AuditAction;
use App\Module\Audit\Domain\Service\AuditServiceInterface;
use App\Shared\Domain\Money\Rounding;
use Cycle\Database\DatabaseInterface;
use DateTimeImmutable;
use Throwable;

use function array_key_exists;
use function is_int;
use function max;
use function mb_substr;
use function min;
use function preg_match;
use function strtoupper;
use function trim;

/**
 * Двойная запись: создание, проведение и сторно проводок.
 *
 * Инварианты:
 *  - дебет = кредит до сохранения (иначе исключение и откат транзакции);
 *  - счета активны;
 *  - закрытый период не создаёт `posted`-проводку;
 *  - авто-проводки идемпотентны по `(source_entity_type, source_entity_id, event_type)`.
 *
 * Ошибка закрытого периода в `postForEvent` не бросается наружу: создаётся
 * запись `failed` с `error_message`, чтобы платёж/счёт не откатывались.
 * Повторная попытка — `accounting:retry-failed` (через `post()`).
 */
final class PostingService implements PostingServiceInterface
{
    private const ENTITY_TYPE = 'accounting_entry';

    public function __construct(
        private readonly AccountingEntryRepositoryInterface $entries,
        private readonly AccountingRuleRepositoryInterface $rules,
        private readonly AccountRepositoryInterface $accounts,
        private readonly AccountingPeriodRepositoryInterface $periods,
        private readonly AuditServiceInterface $auditService,
        private readonly DatabaseInterface $database,
    ) {}

    public function createDraft(PostingDraft $draft): AccountingEntry
    {
        return $this->database->transaction(function () use ($draft): AccountingEntry {
            $this->assertDraftBasics($draft);
            $this->assertAccounts($draft->lines);
            $this->assertPeriodOpen($draft->entryDate);

            $entry = $this->persistDraft($draft, EntryStatus::Draft);

            $this->auditService->log(
                self::ENTITY_TYPE,
                (string) $entry->getId(),
                AuditAction::Create,
                $draft->createdBy,
                [
                    'eventType' => $draft->eventType->value,
                    'entryDate' => $draft->entryDate->format('Y-m-d'),
                    'totalDebit' => $draft->totalDebit(),
                    'totalCredit' => $draft->totalCredit(),
                ],
            );

            return $entry;
        });
    }

    public function post(int $entryId, ?int $actorId = null): AccountingEntry
    {
        return $this->database->transaction(function () use ($entryId, $actorId): AccountingEntry {
            $entry = $this->requireEntryForUpdate($entryId);
            $status = $entry->getStatus();

            if ($status === EntryStatus::Posted) {
                throw AccountingConflictException::alreadyPosted($entryId);
            }
            if ($status === EntryStatus::Reversed) {
                throw AccountingConflictException::alreadyReversed($entryId);
            }

            // Проверяем период до сброса failed → draft: при закрытом периоде
            // сущность не должна остаться изменённой в памяти.
            $this->assertPeriodOpen($entry->getEntryDate());
            $this->assertEntryBalanced($entry);
            $this->assertEntryAccounts($entry);

            if ($status === EntryStatus::Failed) {
                // Retry после открытия периода: сбрасываем ошибку и пробуем снова.
                $entry->resetToDraft();
            }

            $entry->markPosted(new DateTimeImmutable());
            $this->entries->save($entry);

            $this->auditService->log(
                self::ENTITY_TYPE,
                (string) $entryId,
                AuditAction::Update,
                $actorId,
                ['action' => 'post', 'status' => EntryStatus::Posted->value],
            );

            return $entry;
        });
    }

    public function reverse(int $entryId, ?int $actorId = null): AccountingEntry
    {
        return $this->database->transaction(function () use ($entryId, $actorId): AccountingEntry {
            $entry = $this->requireEntryForUpdate($entryId);

            if ($entry->getStatus() === EntryStatus::Reversed) {
                throw AccountingConflictException::alreadyReversed($entryId);
            }
            if ($entry->getStatus() !== EntryStatus::Posted) {
                throw AccountingConflictException::notDraft($entryId);
            }

            $lines = $this->entries->findLines($entryId);
            if ($lines === []) {
                throw AccountingValidationException::emptyLines();
            }

            $reversalDate = new DateTimeImmutable('today');
            $this->assertPeriodOpen($reversalDate);

            $reversalLines = [];
            foreach ($lines as $line) {
                $reversalLines[] = new PostingLine(
                    accountId: $line->getAccountId(),
                    debit: $line->getCredit(),
                    credit: $line->getDebit(),
                    currency: $line->getCurrency(),
                    memo: $line->getMemo(),
                    counterpartyId: $line->getCounterpartyId(),
                    dealId: $line->getDealId(),
                );
            }

            $reversalDraft = new PostingDraft(
                entryDate: $reversalDate,
                description: mb_substr('Сторно: ' . $entry->getDescription(), 0, 255),
                lines: $reversalLines,
                eventType: AccountingEventType::Manual,
                dealId: $entry->getDealId(),
                createdBy: $actorId,
            );

            $this->assertDraftBasics($reversalDraft);

            $reversal = $this->persistDraft($reversalDraft, EntryStatus::Draft);
            $reversal->markPosted(new DateTimeImmutable());
            $reversal->changeReversalOf($entryId);
            $this->entries->save($reversal);

            $entry->markReversed();
            $this->entries->save($entry);

            $this->auditService->log(
                self::ENTITY_TYPE,
                (string) $entryId,
                AuditAction::Update,
                $actorId,
                [
                    'action' => 'reverse',
                    'status' => EntryStatus::Reversed->value,
                    'reversalEntryId' => $reversal->getId(),
                ],
            );

            return $reversal;
        });
    }

    public function postForEvent(
        AccountingEventType $eventType,
        string $sourceEntityType,
        int $sourceEntityId,
        array $context,
    ): ?AccountingEntry {
        $existing = $this->entries->findBySource($sourceEntityType, $sourceEntityId, $eventType);
        if ($existing !== null) {
            return $existing;
        }

        $rule = $this->rules->findByEventType($eventType);
        if ($rule === null || !$rule->isActive()) {
            return null;
        }

        $amount = $context['amount'] ?? 0;
        if ($amount < 0) {
            throw AccountingValidationException::invalidAmount($amount);
        }
        if ($amount === 0) {
            return null;
        }

        $draft = $this->buildEventDraft($eventType, $rule, $sourceEntityType, $sourceEntityId, $amount, $context);

        try {
            return $this->database->transaction(function () use ($draft): AccountingEntry {
                $this->assertDraftBasics($draft);

                try {
                    $this->assertAccounts($draft->lines);
                } catch (AccountingValidationException $exception) {
                    // Неактивный счёт — конфигурационная ошибка: фиксируем
                    // failed-проводку, чтобы её было видно в бухгалтерии.
                    return $this->persistFailed($draft, $exception->getMessage());
                }

                $period = $draft->entryDate->format('Y-m');
                if ($this->isPeriodClosed($draft->entryDate)) {
                    return $this->persistFailed(
                        $draft,
                        AccountingConflictException::periodClosed($period)->getMessage(),
                    );
                }

                $entry = $this->persistDraft($draft, EntryStatus::Draft);
                $entry->markPosted(new DateTimeImmutable());
                $this->entries->save($entry);

                $this->auditService->log(
                    self::ENTITY_TYPE,
                    (string) $entry->getId(),
                    AuditAction::Create,
                    $draft->createdBy,
                    [
                        'eventType' => $draft->eventType->value,
                        'sourceEntityType' => $draft->sourceEntityType,
                        'sourceEntityId' => $draft->sourceEntityId,
                        'entryDate' => $draft->entryDate->format('Y-m-d'),
                    ],
                );

                return $entry;
            });
        } catch (Throwable $exception) {
            // Гонка двух обработчиков одного события: уникальный индекс
            // отверг вставку — возвращаем уже существующую проводку.
            $existing = $this->entries->findBySource($sourceEntityType, $sourceEntityId, $eventType);
            if ($existing !== null) {
                return $existing;
            }

            throw $exception;
        }
    }

    /**
     * @param array{
     *     amount: int,
     *     currency?: string,
     *     description?: string,
     *     entryDate?: \DateTimeImmutable,
     *     dealId?: int|null,
     *     counterpartyId?: int|null,
     *     actorId?: int|null,
     *     vatAmount?: int
     * } $context
     */
    private function buildEventDraft(
        AccountingEventType $eventType,
        AccountingRule $rule,
        string $sourceEntityType,
        int $sourceEntityId,
        int $amount,
        array $context,
    ): PostingDraft {
        $currency = $this->currency($context['currency'] ?? 'RUB');
        $dealId = isset($context['dealId']) ? $context['dealId'] : null;
        $counterpartyId = isset($context['counterpartyId']) ? $context['counterpartyId'] : null;
        if ($dealId !== null && $dealId < 1) {
            $dealId = null;
        }
        if ($counterpartyId !== null && $counterpartyId < 1) {
            $counterpartyId = null;
        }

        $description = trim($context['description'] ?? '');
        if ($description === '') {
            $description = $this->defaultDescription($eventType);
        }
        $description = mb_substr($description, 0, 255);

        $entryDate = $context['entryDate'] ?? new DateTimeImmutable('today');
        if (!$entryDate instanceof DateTimeImmutable) {
            $entryDate = new DateTimeImmutable('today');
        }

        $vat = 0;
        if ($rule->isApplyVat() && $rule->getVatAccountId() !== null) {
            $vat = $this->resolveVatAmount($amount, $rule, $context);
        }

        $creditAmount = $amount - $vat;
        if ($creditAmount < 0) {
            throw AccountingValidationException::invalid('Accounting VAT amount exceeds the entry amount.');
        }

        $memo = $description;
        $lines = [
            new PostingLine(
                accountId: $rule->getDebitAccountId(),
                debit: $amount,
                currency: $currency,
                memo: $memo,
                counterpartyId: $counterpartyId,
                dealId: $dealId,
            ),
        ];

        if ($creditAmount > 0) {
            $lines[] = new PostingLine(
                accountId: $rule->getCreditAccountId(),
                credit: $creditAmount,
                currency: $currency,
                memo: $memo,
                counterpartyId: $counterpartyId,
                dealId: $dealId,
            );
        }

        if ($vat > 0) {
            $vatAccountId = $rule->getVatAccountId();
            if ($vatAccountId === null) {
                throw AccountingValidationException::invalid('Accounting VAT account is not configured.');
            }

            $lines[] = new PostingLine(
                accountId: $vatAccountId,
                credit: $vat,
                currency: $currency,
                memo: 'НДС: ' . $memo,
                counterpartyId: $counterpartyId,
                dealId: $dealId,
            );
        }

        return new PostingDraft(
            entryDate: $entryDate,
            description: $description,
            lines: $lines,
            eventType: $eventType,
            sourceEntityType: $sourceEntityType,
            sourceEntityId: $sourceEntityId,
            dealId: $dealId,
            createdBy: isset($context['actorId']) ? $context['actorId'] : null,
        );
    }

    /**
     * @param array<string, mixed> $context
     */
    private function resolveVatAmount(int $amount, AccountingRule $rule, array $context): int
    {
        if (array_key_exists('vatAmount', $context)) {
            $vat = $context['vatAmount'];
            if (!is_int($vat)) {
                throw AccountingValidationException::invalid('Accounting VAT amount must be an integer.');
            }
            if ($vat < 0) {
                throw AccountingValidationException::invalid('Accounting VAT amount must not be negative.');
            }

            return min($vat, $amount);
        }

        $rateBp = $rule->getVatRateBp() ?? 0;
        if ($rateBp <= 0) {
            return 0;
        }

        // НДС выделяется из суммы счёта (ставка включена в сумму):
        // amount * rate / (10000 + rate).
        $vat = Rounding::halfUp($amount * $rateBp, 10_000 + $rateBp);

        return max(0, min($vat, $amount));
    }

    private function persistDraft(PostingDraft $draft, EntryStatus $status): AccountingEntry
    {
        $entry = new AccountingEntry(
            entryDate: $draft->entryDate,
            description: $draft->description,
            eventType: $draft->eventType,
            sourceEntityType: $draft->sourceEntityType,
            sourceEntityId: $draft->sourceEntityId,
            dealId: $draft->dealId,
            createdBy: $draft->createdBy,
            status: $status,
        );

        $this->entries->save($entry);

        $entryId = $entry->getId();
        if ($entryId === null) {
            throw new \RuntimeException('Failed to persist accounting entry.');
        }

        $lines = [];
        foreach ($draft->lines as $line) {
            $lines[] = new AccountingEntryLine(
                entryId: $entryId,
                accountId: $line->accountId,
                debit: $line->debit,
                credit: $line->credit,
                currency: $line->currency,
                memo: $line->memo,
                counterpartyId: $line->counterpartyId,
                dealId: $line->dealId,
            );
        }

        $this->entries->saveLines($lines);

        return $entry;
    }

    private function persistFailed(PostingDraft $draft, string $message): AccountingEntry
    {
        $entry = $this->persistDraft($draft, EntryStatus::Draft);
        $entry->markFailed($message);
        $this->entries->save($entry);

        $this->auditService->log(
            self::ENTITY_TYPE,
            (string) $entry->getId(),
            AuditAction::Create,
            $draft->createdBy,
            [
                'eventType' => $draft->eventType->value,
                'sourceEntityType' => $draft->sourceEntityType,
                'sourceEntityId' => $draft->sourceEntityId,
                'status' => EntryStatus::Failed->value,
                'error' => $message,
            ],
        );

        return $entry;
    }

    private function requireEntryForUpdate(int $entryId): AccountingEntry
    {
        return $this->entries->findByIdForUpdate($entryId)
            ?? throw AccountingNotFoundException::forEntry($entryId);
    }

    private function assertDraftBasics(PostingDraft $draft): void
    {
        if ($draft->lines === []) {
            throw AccountingValidationException::emptyLines();
        }
        if (!$draft->isBalanced()) {
            throw AccountingValidationException::unbalanced($draft->totalDebit(), $draft->totalCredit());
        }
        if ($draft->totalDebit() <= 0) {
            throw AccountingValidationException::invalid('Accounting entry amount must be positive.');
        }

        $currency = null;
        foreach ($draft->lines as $line) {
            if ($currency === null) {
                $currency = $line->currency;
            } elseif ($currency !== $line->currency) {
                throw AccountingValidationException::invalid(
                    'Accounting entry lines must use a single currency.',
                );
            }
        }
    }

    /**
     * @param list<PostingLine> $lines
     */
    private function assertAccounts(array $lines): void
    {
        $checked = [];

        foreach ($lines as $line) {
            if (isset($checked[$line->accountId])) {
                continue;
            }
            $checked[$line->accountId] = true;

            $account = $this->accounts->findById($line->accountId);
            if ($account === null) {
                throw AccountingNotFoundException::forAccount($line->accountId);
            }
            if (!$account->isActive()) {
                throw AccountingValidationException::inactiveAccount($line->accountId);
            }
        }
    }

    private function assertEntryBalanced(AccountingEntry $entry): void
    {
        $entryId = $entry->getId();
        if ($entryId === null) {
            throw AccountingValidationException::emptyLines();
        }

        $lines = $this->entries->findLines($entryId);
        if ($lines === []) {
            throw AccountingValidationException::emptyLines();
        }

        $debit = 0;
        $credit = 0;
        foreach ($lines as $line) {
            $debit += $line->getDebit();
            $credit += $line->getCredit();
        }

        if ($debit !== $credit) {
            throw AccountingValidationException::unbalanced($debit, $credit);
        }
    }

    private function assertEntryAccounts(AccountingEntry $entry): void
    {
        $entryId = $entry->getId();
        if ($entryId === null) {
            return;
        }

        $checked = [];
        foreach ($this->entries->findLines($entryId) as $line) {
            $accountId = $line->getAccountId();
            if (isset($checked[$accountId])) {
                continue;
            }
            $checked[$accountId] = true;

            $account = $this->accounts->findById($accountId);
            if ($account === null) {
                throw AccountingNotFoundException::forAccount($accountId);
            }
            if (!$account->isActive()) {
                throw AccountingValidationException::inactiveAccount($accountId);
            }
        }
    }

    private function assertPeriodOpen(DateTimeImmutable $date): void
    {
        $period = $date->format('Y-m');
        $entity = $this->periods->findByPeriod($period);

        if ($entity !== null && $entity->isClosed()) {
            throw AccountingConflictException::periodClosed($period);
        }
    }

    private function isPeriodClosed(DateTimeImmutable $date): bool
    {
        $entity = $this->periods->findByPeriod($date->format('Y-m'));

        return $entity !== null && $entity->isClosed();
    }

    private function currency(mixed $currency): string
    {
        $code = strtoupper(trim((string) $currency));
        if (preg_match('/^[A-Z]{3}$/', $code) !== 1) {
            throw AccountingValidationException::invalid('Accounting currency must be a 3-letter ISO code.');
        }

        return $code;
    }

    private function defaultDescription(AccountingEventType $eventType): string
    {
        return match ($eventType) {
            AccountingEventType::InvoiceCreated => 'Выставлен счёт',
            AccountingEventType::InvoicePaymentRegistered => 'Оплата счёта',
            AccountingEventType::DealWon => 'Сделка выиграна',
            AccountingEventType::DealLost => 'Сделка проиграна',
            AccountingEventType::Manual => 'Ручная проводка',
        };
    }
}
