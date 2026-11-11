<?php

declare(strict_types=1);

namespace App\Module\Accounting\Api\Presenter;

use App\Api\Shared\Presenter\PresenterInterface;
use App\Module\Accounting\Domain\Entity\AccountingEntry;
use App\Module\Accounting\Domain\Entity\AccountingEntryLine;
use App\Module\Accounting\Domain\Repository\AccountRepositoryInterface;

use function array_map;
use function is_array;

/**
 * Проводка вместе со строками Дт/Кт.
 *
 * @implements PresenterInterface<mixed>
 */
final readonly class AccountingEntryPresenter implements PresenterInterface
{
    public function __construct(
        private AccountRepositoryInterface $accounts,
    ) {}

    public function present(mixed $value): array
    {
        if (!is_array($value) || !($value['entry'] ?? null) instanceof AccountingEntry) {
            return [];
        }

        /** @var AccountingEntry $entry */
        $entry = $value['entry'];
        /** @var list<AccountingEntryLine> $lines */
        $lines = is_array($value['lines'] ?? null) ? $value['lines'] : [];

        return [
            'id' => $entry->getId(),
            'entryDate' => $entry->getEntryDate()->format('Y-m-d'),
            'description' => $entry->getDescription(),
            'sourceEntityType' => $entry->getSourceEntityType(),
            'sourceEntityId' => $entry->getSourceEntityId(),
            'eventType' => $entry->getEventType()->value,
            'dealId' => $entry->getDealId(),
            'status' => $entry->getStatus()->value,
            'errorMessage' => $entry->getErrorMessage(),
            'postedAt' => $entry->getPostedAt()?->format(DATE_ATOM),
            'reversalOfId' => $entry->getReversalOfId(),
            'createdBy' => $entry->getCreatedBy(),
            'createdAt' => $entry->getCreatedAt()->format(DATE_ATOM),
            'updatedAt' => $entry->getUpdatedAt()?->format(DATE_ATOM),
            'lines' => array_map($this->presentLine(...), $lines),
        ];
    }

    private function presentLine(AccountingEntryLine $line): array
    {
        $account = $this->accounts->findById($line->getAccountId());

        return [
            'id' => $line->getId(),
            'entryId' => $line->getEntryId(),
            'accountId' => $line->getAccountId(),
            'accountCode' => $account?->getCode(),
            'accountName' => $account?->getName(),
            'debit' => $line->getDebit(),
            'credit' => $line->getCredit(),
            'amount' => $line->getAmount(),
            'currency' => $line->getCurrency(),
            'memo' => $line->getMemo(),
            'counterpartyId' => $line->getCounterpartyId(),
            'dealId' => $line->getDealId(),
            'createdAt' => $line->getCreatedAt()->format(DATE_ATOM),
        ];
    }
}
