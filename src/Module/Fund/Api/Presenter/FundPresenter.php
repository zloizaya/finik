<?php

declare(strict_types=1);

namespace App\Module\Fund\Api\Presenter;

use App\Api\Shared\Presenter\PresenterInterface;
use App\Module\Fund\Domain\Entity\Fund;
use App\Module\Fund\Domain\Repository\FundRepositoryInterface;
use App\Module\Fund\Domain\Service\FundBalanceCalculator;
use App\Module\LegalEntity\Domain\Entity\LegalEntity;
use App\Module\LegalEntity\Domain\Repository\LegalEntityRepositoryInterface;
use App\Module\Settings\Domain\Service\SettingsServiceInterface;
use App\Module\Wallet\Domain\Entity\Wallet;
use App\Module\Wallet\Domain\Repository\WalletRepositoryInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use DateTimeImmutable;

use function array_unique;
use function array_values;
use function strtoupper;

/**
 * @implements PresenterInterface<Fund>
 */
final readonly class FundPresenter implements PresenterInterface
{
    public function __construct(
        private FundRepositoryInterface $funds,
        private WalletRepositoryInterface $wallets,
        private LegalEntityRepositoryInterface $legalEntities,
        private SettingsServiceInterface $settings,
        private FundBalanceCalculator $calculator,
    ) {}

    public function present(mixed $value): array
    {
        if (!$value instanceof Fund) {
            return [];
        }

        $walletId = $value->getWalletId();
        $legalEntityId = $value->getLegalEntityId();
        $wallet = $walletId !== null ? $this->wallets->findById($walletId) : null;
        $legalEntity = $legalEntityId !== null
            ? $this->legalEntities->findById($legalEntityId)
            : null;
        $fundId = $value->getId() ?? 0;
        $balance = $fundId > 0
            ? ($this->funds->aggregateBalancesByFund(new DateTimeImmutable())[$fundId] ?? 0)
            : 0;

        return $this->presentFund(
            $value,
            $wallet,
            $legalEntity,
            strtoupper($this->settings->getDefaultCurrency()),
            $balance,
        );
    }

    /**
     * Пакетное представление страницы: кошельки, юрлица и остатки загружаются одним запросом каждый.
     *
     * @param PaginatedResult<Fund> $page
     * @param list<int>|null $legalEntityFilter
     * @return PaginatedResult<array<string, mixed>>
     */
    public function presentPage(PaginatedResult $page, ?array $legalEntityFilter = null): PaginatedResult
    {
        $asOf = new DateTimeImmutable();
        $baseCurrency = strtoupper($this->settings->getDefaultCurrency());
        $balances = $this->funds->aggregateBalancesByFund($asOf, $legalEntityFilter);

        /** @var array<int, Wallet> $walletMap */
        $walletMap = [];
        foreach ($this->wallets->findAll() as $wallet) {
            $walletId = $wallet->getId();

            if ($walletId !== null) {
                $walletMap[$walletId] = $wallet;
            }
        }

        $legalEntityIds = [];
        foreach ($page->getItems() as $fund) {
            $legalEntityId = $fund->getLegalEntityId();

            if ($legalEntityId !== null) {
                $legalEntityIds[] = $legalEntityId;
            }
        }

        /** @var array<int, LegalEntity> $legalEntityMap */
        $legalEntityMap = [];
        if ($legalEntityIds !== []) {
            foreach ($this->legalEntities->findByIds(array_values(array_unique($legalEntityIds))) as $legalEntity) {
                $legalEntityId = $legalEntity->getId();

                if ($legalEntityId !== null) {
                    $legalEntityMap[$legalEntityId] = $legalEntity;
                }
            }
        }

        /** @var list<array<string, mixed>> $rows */
        $rows = [];
        foreach ($page->getItems() as $fund) {
            $walletId = $fund->getWalletId();
            $legalEntityId = $fund->getLegalEntityId();
            $fundId = $fund->getId() ?? 0;

            $rows[] = $this->presentFund(
                $fund,
                $walletId !== null ? ($walletMap[$walletId] ?? null) : null,
                $legalEntityId !== null ? ($legalEntityMap[$legalEntityId] ?? null) : null,
                $baseCurrency,
                $fundId > 0 ? ($balances[$fundId] ?? 0) : 0,
            );
        }

        return new PaginatedResult(
            $rows,
            $page->getTotal(),
            $page->getPage(),
            $page->getPerPage(),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function presentFund(
        Fund $fund,
        ?Wallet $wallet,
        ?LegalEntity $legalEntity,
        string $baseCurrency,
        int $balance,
    ): array {
        $currency = $wallet !== null
            ? strtoupper($wallet->getCurrency())
            : $baseCurrency;

        return [
            'id' => $fund->getId(),
            'name' => $fund->getName(),
            'description' => $fund->getDescription(),
            'targetAmount' => $fund->getTargetAmount(),
            'walletId' => $fund->getWalletId(),
            'walletName' => $wallet?->getName(),
            'walletCurrency' => $wallet !== null ? strtoupper($wallet->getCurrency()) : null,
            'legalEntityId' => $fund->getLegalEntityId(),
            'legalEntityName' => $legalEntity?->getName(),
            'isActive' => $fund->isActive(),
            'sortOrder' => $fund->getSortOrder(),
            'currency' => $currency,
            'balance' => $balance,
            'progressPercent' => $this->calculator->progressPercent($balance, $fund->getTargetAmount()),
            'createdAt' => $fund->getCreatedAt()->format(DATE_ATOM),
            'updatedAt' => $fund->getUpdatedAt()?->format(DATE_ATOM),
        ];
    }
}
