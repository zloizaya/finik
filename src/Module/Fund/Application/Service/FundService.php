<?php

declare(strict_types=1);

namespace App\Module\Fund\Application\Service;

use App\Module\Audit\Domain\Enum\AuditAction;
use App\Module\Audit\Domain\Service\AuditServiceInterface;
use App\Module\Currency\Domain\Service\CurrencyServiceInterface;
use App\Module\Fund\Domain\Entity\Fund;
use App\Module\Fund\Domain\Entity\FundAllocation;
use App\Module\Fund\Domain\Exception\FundAllocationNotFoundException;
use App\Module\Fund\Domain\Exception\FundNameAlreadyExistsException;
use App\Module\Fund\Domain\Exception\FundNotFoundException;
use App\Module\Fund\Domain\Exception\FundValidationException;
use App\Module\Fund\Domain\Repository\FundAllocationRepositoryInterface;
use App\Module\Fund\Domain\Repository\FundRepositoryInterface;
use App\Module\Fund\Domain\Service\FundBalanceCalculator;
use App\Module\Fund\Domain\Service\FundServiceInterface;
use App\Module\LegalEntity\Domain\Repository\LegalEntityRepositoryInterface;
use App\Module\Settings\Domain\Service\SettingsServiceInterface;
use App\Module\Transaction\Domain\Repository\TransactionRepositoryInterface;
use App\Module\Wallet\Domain\Entity\Wallet;
use App\Module\Wallet\Domain\Repository\WalletRepositoryInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\Domain\Money\Rounding;
use DateTimeImmutable;

use function array_key_exists;
use function array_merge;
use function ctype_digit;
use function is_bool;
use function is_int;
use function is_string;
use function preg_match;
use function strtoupper;
use function trim;

final readonly class FundService implements FundServiceInterface
{
    private const ENTITY_TYPE = 'fund';
    private const ALLOCATION_ENTITY_TYPE = 'fund_allocation';

    public function __construct(
        private FundRepositoryInterface $funds,
        private FundAllocationRepositoryInterface $allocations,
        private WalletRepositoryInterface $wallets,
        private LegalEntityRepositoryInterface $legalEntities,
        private TransactionRepositoryInterface $transactions,
        private SettingsServiceInterface $settings,
        private CurrencyServiceInterface $currencyService,
        private AuditServiceInterface $auditService,
        private FundBalanceCalculator $calculator,
    ) {}

    public function createFund(array $data): Fund
    {
        $name = $this->requireName($data['name'] ?? null);
        $legalEntityId = $this->intOrNull($data['legalEntityId'] ?? null);
        $walletId = $this->intOrNull($data['walletId'] ?? null);

        $this->assertLegalEntity($legalEntityId);
        $this->assertWallet($walletId);
        $this->assertUniqueName($name, $legalEntityId);

        $fund = new Fund(
            $name,
            $this->stringOrNull($data['description'] ?? null),
            $this->targetAmountOrNull($data),
            $walletId,
            $legalEntityId,
            $this->boolOrDefault($data['isActive'] ?? true),
            $this->sortOrderOrDefault($data['sortOrder'] ?? 0),
        );

        $this->funds->save($fund);

        $this->auditService->log(self::ENTITY_TYPE, (string) $fund->getId(), AuditAction::Create);

        return $fund;
    }

    public function updateFund(int $id, array $data): Fund
    {
        $fund = $this->findById($id);

        if (array_key_exists('name', $data) || array_key_exists('legalEntityId', $data)) {
            $name = array_key_exists('name', $data) ? $this->requireName($data['name']) : $fund->getName();
            $legalEntityId = array_key_exists('legalEntityId', $data)
                ? $this->intOrNull($data['legalEntityId'])
                : $fund->getLegalEntityId();

            $this->assertLegalEntity($legalEntityId);
            $this->assertUniqueName($name, $legalEntityId, $id);

            if ($name !== $fund->getName()) {
                $fund->changeName($name);
            }
            $fund->changeLegalEntity($legalEntityId);
        }

        if (array_key_exists('description', $data)) {
            $fund->changeDescription($this->stringOrNull($data['description']));
        }

        if (array_key_exists('targetAmount', $data)) {
            $fund->changeTargetAmount($this->targetAmountOrNull($data));
        }

        if (array_key_exists('walletId', $data)) {
            $walletId = $this->intOrNull($data['walletId']);
            $this->assertWallet($walletId);
            $fund->changeWallet($walletId);
        }

        if (array_key_exists('isActive', $data)) {
            $fund->changeActive($this->boolOrDefault($data['isActive'], $fund->isActive()));
        }

        if (array_key_exists('sortOrder', $data)) {
            $fund->changeSortOrder($this->sortOrderOrDefault($data['sortOrder']));
        }

        $this->funds->save($fund);

        $this->auditService->log(self::ENTITY_TYPE, (string) $id, AuditAction::Update);

        return $fund;
    }

    public function deleteFund(int $id): void
    {
        $fund = $this->findById($id);
        $fund->deactivate();
        $this->funds->save($fund);

        $this->auditService->log(self::ENTITY_TYPE, (string) $id, AuditAction::Delete);
    }

    public function findById(int $id): Fund
    {
        $fund = $this->funds->findById($id);

        if ($fund === null) {
            throw FundNotFoundException::forId($id);
        }

        return $fund;
    }

    public function findAll(?bool $isActive = null, ?array $legalEntityFilter = null): array
    {
        return $this->funds->findAll($isActive, $legalEntityFilter);
    }

    public function findPage(
        PaginationParams $params,
        ?bool $isActive = null,
        ?array $legalEntityFilter = null,
    ): PaginatedResult {
        return $this->funds->findPage($params, $isActive, $legalEntityFilter);
    }

    public function allocate(
        int $fundId,
        int $amount,
        DateTimeImmutable $date,
        ?string $description,
        int $userId,
    ): FundAllocation {
        $this->findById($fundId);

        if ($amount === 0) {
            throw FundValidationException::invalidAmount();
        }

        if ($amount < 0) {
            $available = $this->fundBalanceAtDate($fundId, $date);

            if ($available + $amount < 0) {
                throw FundValidationException::insufficientBalance(-$amount, $available);
            }
        }

        $allocation = new FundAllocation(
            $fundId,
            $date,
            $amount,
            $this->stringOrNull($description),
            $userId > 0 ? $userId : null,
        );

        $this->allocations->save($allocation);

        $this->auditService->log(
            self::ALLOCATION_ENTITY_TYPE,
            (string) $allocation->getId(),
            AuditAction::Create,
            $userId > 0 ? $userId : null,
        );

        return $allocation;
    }

    public function listAllocations(
        int $fundId,
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null,
    ): array {
        $this->findById($fundId);

        return $this->allocations->findByFund($fundId, $from, $to);
    }

    public function deleteAllocation(int $fundId, int $allocationId): void
    {
        $this->findById($fundId);

        $allocation = $this->allocations->findById($allocationId);

        if ($allocation === null || $allocation->getFundId() !== $fundId) {
            throw FundAllocationNotFoundException::forId($allocationId);
        }

        $this->allocations->delete($allocation);

        $this->auditService->log(
            self::ALLOCATION_ENTITY_TYPE,
            (string) $allocationId,
            AuditAction::Delete,
        );
    }

    public function getBalances(
        DateTimeImmutable $asOf,
        ?string $baseCurrency = null,
        ?array $legalEntityFilter = null,
    ): array {
        $base = $this->baseCurrency($baseCurrency);
        $funds = $this->funds->findAll(true, $legalEntityFilter);
        $aggregated = $this->funds->aggregateBalancesByFund($asOf, $legalEntityFilter);
        $wallets = $this->walletMap();
        $warnings = [];
        $rows = [];
        $totalAllocated = 0;

        foreach ($funds as $fund) {
            $fundId = $fund->getId();

            if ($fundId === null) {
                continue;
            }

            $balance = $aggregated[$fundId] ?? 0;
            $currency = $this->currencyForFund($fund, $wallets, $base);
            $balanceBase = $this->convert($balance, $currency, $base, $asOf, $warnings);

            $rows[] = [
                'id' => $fundId,
                'name' => $fund->getName(),
                'currency' => $currency,
                'balance' => $balance,
                'balanceBase' => $balanceBase,
                'targetAmount' => $fund->getTargetAmount(),
                'progressPercent' => $this->calculator->progressPercent($balance, $fund->getTargetAmount()),
                'walletId' => $fund->getWalletId(),
                'legalEntityId' => $fund->getLegalEntityId(),
                'isActive' => $fund->isActive(),
                'sortOrder' => $fund->getSortOrder(),
            ];

            $totalAllocated += $balanceBase;
        }

        return [
            'asOf' => $asOf->format('Y-m-d'),
            'baseCurrency' => $base,
            'funds' => $rows,
            'totalAllocated' => $totalAllocated,
            'warnings' => $warnings,
        ];
    }

    public function getFreeCash(DateTimeImmutable $asOf, ?string $baseCurrency = null): array
    {
        $base = $this->baseCurrency($baseCurrency);
        $warnings = [];
        $wallets = $this->walletMap();
        $walletBalances = $this->transactions->sumSignedByWalletsUpTo($asOf);
        $total = 0;

        foreach ($walletBalances as $walletId => $balance) {
            $wallet = $wallets[$walletId] ?? null;

            if ($wallet === null) {
                continue;
            }

            $total += $this->convert(
                $balance,
                strtoupper($wallet->getCurrency()),
                $base,
                $asOf,
                $warnings,
            );
        }

        $balances = $this->getBalances($asOf, $base);
        $allocated = $balances['totalAllocated'];
        $warnings = array_merge($warnings, $balances['warnings']);
        $ratio = $this->calculator->safetyRatioPermille($this->settings->get('fund.safety_ratio'));

        return [
            'asOf' => $asOf->format('Y-m-d'),
            'baseCurrency' => $base,
            'total' => $total,
            'allocated' => $allocated,
            'free' => $this->calculator->freeCash($total, $allocated),
            'safetyRatioPermille' => $ratio,
            'warnings' => $warnings,
        ];
    }

    public function fundBalanceAtDate(int $fundId, DateTimeImmutable $asOf): int
    {
        $this->findById($fundId);

        return $this->funds->aggregateBalancesByFund($asOf)[$fundId] ?? 0;
    }

    /**
     * @return array<int, Wallet>
     */
    private function walletMap(): array
    {
        $map = [];

        foreach ($this->wallets->findAll() as $wallet) {
            $id = $wallet->getId();

            if ($id !== null) {
                $map[$id] = $wallet;
            }
        }

        return $map;
    }

    /**
     * @param array<int, Wallet> $wallets
     */
    private function currencyForFund(Fund $fund, array $wallets, string $base): string
    {
        $walletId = $fund->getWalletId();

        if ($walletId !== null && isset($wallets[$walletId])) {
            return strtoupper($wallets[$walletId]->getCurrency());
        }

        return $base;
    }

    /**
     * @param list<array<string, mixed>> $warnings
     */
    private function convert(
        int $amount,
        string $currency,
        string $base,
        DateTimeImmutable $date,
        array &$warnings,
    ): int {
        $result = $this->calculator->convertToBase(
            $amount,
            $currency,
            $base,
            $date,
            function (string $from, string $to, DateTimeImmutable $at): ?array {
                $rate = $this->currencyService->getRate($from, $to, $at);

                return $rate === null ? null : ['rate' => $rate, 'inverted' => false];
            },
        );

        if ($result['warning']) {
            $warnings[] = [
                'code' => 'currency_rate_unavailable',
                'currency' => $currency,
                'baseCurrency' => $base,
                'date' => $date->format('Y-m-d'),
                'amount' => $amount,
                'itemsCount' => 1,
                'truncated' => false,
            ];
        }

        return $result['amount'];
    }

    private function baseCurrency(?string $baseCurrency): string
    {
        if ($baseCurrency !== null && trim($baseCurrency) !== '') {
            return strtoupper(trim($baseCurrency));
        }

        return strtoupper($this->settings->getDefaultCurrency());
    }

    private function assertLegalEntity(?int $legalEntityId): void
    {
        if ($legalEntityId !== null && $this->legalEntities->findById($legalEntityId) === null) {
            throw FundValidationException::missingLegalEntity($legalEntityId);
        }
    }

    private function assertWallet(?int $walletId): void
    {
        if ($walletId !== null && $this->wallets->findById($walletId) === null) {
            throw FundValidationException::missingWallet($walletId);
        }
    }

    private function assertUniqueName(string $name, ?int $legalEntityId, ?int $excludeId = null): void
    {
        $existing = $this->funds->findByNameAndScope($name, $legalEntityId);

        if ($existing !== null && $existing->getId() !== $excludeId) {
            throw FundNameAlreadyExistsException::forName($name);
        }
    }

    private function requireName(mixed $value): string
    {
        $name = $this->stringOrNull($value);

        if ($name === null || trim($name) === '') {
            throw FundValidationException::invalidField('name');
        }

        return trim($name);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function targetAmountOrNull(array $data): ?int
    {
        if (!array_key_exists('targetAmount', $data)) {
            return null;
        }

        $value = $data['targetAmount'];

        if ($value === null || $value === '') {
            return null;
        }

        if (!is_int($value) && !(is_string($value) && ctype_digit($value))) {
            throw FundValidationException::invalidTargetAmount();
        }

        $amount = (int) $value;

        if ($amount < 0) {
            throw FundValidationException::invalidTargetAmount();
        }

        return $amount;
    }

    private function sortOrderOrDefault(mixed $value): int
    {
        if (is_int($value)) {
            return $value;
        }

        if (is_string($value) && preg_match('/^-?\d+$/', $value) === 1) {
            return (int) $value;
        }

        return 0;
    }

    private function intOrNull(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value > 0 ? $value : null;
        }

        if (is_string($value) && ctype_digit($value)) {
            $int = (int) $value;

            return $int > 0 ? $int : null;
        }

        return null;
    }

    private function stringOrNull(mixed $value): ?string
    {
        return is_string($value) ? $value : null;
    }

    private function boolOrDefault(mixed $value, bool $default = true): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if (is_int($value)) {
            return $value === 1;
        }

        if (is_string($value)) {
            return match ($value) {
                '1', 'true' => true,
                '0', 'false' => false,
                default => $default,
            };
        }

        return $default;
    }
}
