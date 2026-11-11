<?php

declare(strict_types=1);

namespace App\Module\Accounting\Api\Presenter;

use App\Api\Shared\Presenter\PresenterInterface;
use App\Module\Accounting\Domain\Entity\Account;
use App\Module\Accounting\Domain\Entity\AccountingRule;
use App\Module\Accounting\Domain\Repository\AccountRepositoryInterface;

/**
 * Правило автоматической проводки с кодами счетов.
 *
 * @implements PresenterInterface<AccountingRule>
 */
final readonly class AccountingRulePresenter implements PresenterInterface
{
    public function __construct(
        private AccountRepositoryInterface $accounts,
    ) {}

    public function present(mixed $value): array
    {
        if (!$value instanceof AccountingRule) {
            return [];
        }

        return [
            'id' => $value->getId(),
            'eventType' => $value->getEventType()->value,
            'debitAccountId' => $value->getDebitAccountId(),
            'debitAccount' => $this->account($value->getDebitAccountId()),
            'creditAccountId' => $value->getCreditAccountId(),
            'creditAccount' => $this->account($value->getCreditAccountId()),
            'vatAccountId' => $value->getVatAccountId(),
            'vatAccount' => $this->account($value->getVatAccountId()),
            'vatRateBp' => $value->getVatRateBp(),
            'applyVat' => $value->isApplyVat(),
            'isActive' => $value->isActive(),
            'createdAt' => $value->getCreatedAt()->format(DATE_ATOM),
            'updatedAt' => $value->getUpdatedAt()?->format(DATE_ATOM),
        ];
    }

    /**
     * @return array{id: int, code: string, name: string}|null
     */
    private function account(?int $accountId): ?array
    {
        if ($accountId === null) {
            return null;
        }

        $account = $this->accounts->findById($accountId);
        $id = $account?->getId();
        if (!$account instanceof Account || $id === null) {
            return null;
        }

        return [
            'id' => $id,
            'code' => $account->getCode(),
            'name' => $account->getName(),
        ];
    }
}
