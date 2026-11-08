<?php

declare(strict_types=1);

namespace App\Module\TransactionTemplate\Api\Presenter;

use App\Module\Category\Domain\Repository\CategoryRepositoryInterface;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\Project\Domain\Repository\ProjectRepositoryInterface;
use App\Module\TransactionTemplate\Domain\Entity\TransactionTemplate;
use App\Module\Wallet\Domain\Repository\WalletRepositoryInterface;
use App\Api\Shared\Presenter\PresenterInterface;

/**
 * @implements PresenterInterface<TransactionTemplate>
 */
final readonly class TransactionTemplatePresenter implements PresenterInterface
{
    public function __construct(
        private WalletRepositoryInterface $wallets,
        private CategoryRepositoryInterface $categories,
        private CounterpartyRepositoryInterface $counterparties,
        private ProjectRepositoryInterface $projects,
    ) {}

    public function present(mixed $value): array
    {
        if (!$value instanceof TransactionTemplate) {
            throw new \InvalidArgumentException('Expected TransactionTemplate.');
        }

        $walletNames = [];
        $walletId = $value->getWalletId();
        if ($walletId !== null) {
            $walletNames[$walletId] = $this->wallets->findById($walletId)?->getName();
        }
        $toWalletId = $value->getToWalletId();
        if ($toWalletId !== null) {
            $walletNames[$toWalletId] = $this->wallets->findById($toWalletId)?->getName();
        }
        $categoryId = $value->getCategoryId();
        $categoryName = $categoryId !== null ? $this->categories->findById($categoryId)?->getName() : null;
        $counterpartyId = $value->getCounterpartyId();
        $counterpartyName = $counterpartyId !== null ? $this->counterparties->findById($counterpartyId)?->getName() : null;
        $projectId = $value->getProjectId();
        $projectName = $projectId !== null ? $this->projects->findById($projectId)?->getName() : null;

        return [
            'id' => $value->getId(),
            'name' => $value->getName(),
            'type' => $value->getType(),
            'walletId' => $walletId,
            'walletName' => $walletId !== null ? ($walletNames[$walletId] ?? null) : null,
            'toWalletId' => $toWalletId,
            'toWalletName' => $toWalletId !== null ? ($walletNames[$toWalletId] ?? null) : null,
            'categoryId' => $categoryId,
            'categoryName' => $categoryName,
            'counterpartyId' => $counterpartyId,
            'counterpartyName' => $counterpartyName,
            'projectId' => $projectId,
            'projectName' => $projectName,
            'amount' => $value->getAmount(),
            'description' => $value->getDescription(),
            'vatRate' => $value->getVatRate(),
            'vatIncluded' => $value->isVatIncluded(),
            'createdBy' => $value->getCreatedBy(),
            'legalEntityId' => $value->getLegalEntityId(),
            'isShared' => $value->isShared(),
            'createdAt' => $value->getCreatedAt()->format(DATE_ATOM),
            'updatedAt' => $value->getUpdatedAt()?->format(DATE_ATOM),
        ];
    }
}
