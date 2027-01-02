<?php

declare(strict_types=1);

namespace Tests\Unit\Tax;

use App\Module\Tax\Application\Service\TaxService;
use Codeception\Test\Unit;
use Yiisoft\Validator\Validator;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use DateTimeImmutable;

class TaxServiceSimpleTest extends Unit
{
    public function testInstantiates(): void
    {
        $validator = new Validator();
        $tx = new class implements \App\Module\Transaction\Domain\Repository\TransactionRepositoryInterface {
            public function findById(int $id): ?\App\Module\Transaction\Domain\Entity\Transaction { return null; }
            public function findByIds(array $ids): array { return []; }
            public function findAll(bool $includeDeleted = false, ?int $departmentId = null): array { return []; }
            public function save(\App\Module\Transaction\Domain\Entity\Transaction $tx): void {}
            public function delete(\App\Module\Transaction\Domain\Entity\Transaction $tx): void {}
            public function findByWallet(int $walletId, bool $includeDeleted = false): array { return []; }
            public function findByWalletUpTo(int $walletId, \DateTimeImmutable $asOf): array { return []; }
            public function findByTypeAndDateRange(string $type, \DateTimeImmutable $from, \DateTimeImmutable $to): array { return []; }
            public function countByWallet(int $walletId): int { return 0; }
            public function findByWalletPaged(int $walletId, PaginationParams $params): PaginatedResult { return PaginatedResult::empty(); }
            public function findAllPaged(array $criteria = [], array $order = [], ?PaginationParams $params = null): PaginatedResult { return PaginatedResult::empty(); }
            public function findPage(PaginationParams $params, ?int $walletId = null, ?string $type = null, ?DateTimeImmutable $from = null, ?DateTimeImmutable $to = null, ?int $projectId = null, bool $includeDeleted = false, array|null $allowedWalletIds = null, array|null $legalEntityFilter = null, ?int $departmentId = null, ?int $amountFrom = null, ?int $amountTo = null, ?int $categoryId = null, ?int $counterpartyId = null, ?int $employeeId = null): PaginatedResult { return PaginatedResult::empty(); }
            public function findWithDeleted(int $id): ?\App\Module\Transaction\Domain\Entity\Transaction { return null; }
            public function findByPeriod(\DateTimeImmutable $from, \DateTimeImmutable $to, bool $includeDeleted = false): array { return []; }
            public function findByWalletAndPeriod(int $walletId, \DateTimeImmutable $from, \DateTimeImmutable $to, bool $includeDeleted = false): array { return []; }
            public function findByCategory(int $categoryId): array { return []; }
            public function findExpensesByPeriod(?int $categoryId, \DateTimeImmutable $from, \DateTimeImmutable $to): array { return []; }
            public function findExpensesByProject(int $projectId, \DateTimeImmutable $from, \DateTimeImmutable $to): array { return []; }
            public function findByTransferGroup(int $transferGroupId, bool $includeDeleted = false): array { return []; }
            public function deleteByTransferGroup(string $groupId): void {}
            public function findByTransaction(int $transactionId): array { return []; }
            public function findByCounterparty(int $counterpartyId): array { return []; }
            public function findByInvoice(int $invoiceId): array { return []; }
            public function restore(\App\Module\Transaction\Domain\Entity\Transaction $tx): void {}
            public function aggregatePeriodTotals(\DateTimeImmutable $from, \DateTimeImmutable $to, ?int $projectId = null, ?array $legalEntityFilter = null, bool $unlinkedOnly = false, ?int $departmentId = null): array { return []; }
            public function aggregateCategoryBalanceAsOf(\DateTimeImmutable $asOf, ?array $legalEntityFilter = null, ?int $departmentId = null): array { return []; }
            public function aggregateCategoryTurnover(\DateTimeImmutable $from, \DateTimeImmutable $to, ?array $legalEntityFilter = null, ?int $departmentId = null): array { return []; }
            public function findByCategoryAndPeriod(int $categoryId, \DateTimeImmutable $from, \DateTimeImmutable $to, ?array $legalEntityFilter = null, ?int $departmentId = null): array { return []; }
            public function aggregatePeriodVat(\DateTimeImmutable $from, \DateTimeImmutable $to, ?array $legalEntityFilter = null, ?int $departmentId = null): array { return []; }
            public function aggregateInOutByDate(\DateTimeImmutable $from, \DateTimeImmutable $to, ?int $walletId = null, ?array $legalEntityFilter = null): array { return []; }
            public function aggregateExpenseStatsByCategory(\DateTimeImmutable $from, \DateTimeImmutable $to, ?int $categoryId = null, ?int $counterpartyId = null, ?array $legalEntityFilter = null): array { return []; }
            public function aggregateExpenseStatsByCounterparty(\DateTimeImmutable $from, \DateTimeImmutable $to, ?int $categoryId = null, ?int $counterpartyId = null, ?array $legalEntityFilter = null): array { return []; }
            public function aggregateExpenseDailyCountsByCategory(\DateTimeImmutable $from, \DateTimeImmutable $to, ?int $categoryId = null, ?int $counterpartyId = null, ?array $legalEntityFilter = null): array { return []; }
            public function aggregateExpenseDailyCountsByCounterparty(\DateTimeImmutable $from, \DateTimeImmutable $to, ?int $categoryId = null, ?int $counterpartyId = null, ?array $legalEntityFilter = null): array { return []; }
            public function findExpenseCandidates(\DateTimeImmutable $from, \DateTimeImmutable $to, ?int $categoryId = null, ?int $counterpartyId = null, ?array $legalEntityFilter = null): array { return []; }
            public function findVatRetroCandidates(\DateTimeImmutable $from, \DateTimeImmutable $to, int $limit): array { return []; }
            public function aggregateTurnoverByCounterparty(\DateTimeImmutable $from, \DateTimeImmutable $to, ?array $walletIds = null): array { return []; }
            public function aggregateByCounterpartyPeriod(\DateTimeImmutable $from, \DateTimeImmutable $to, ?array $counterpartyIds = null, ?array $walletIds = null, ?int $projectId = null, ?array $legalEntityFilter = null): array { return []; }
            public function firstIncomeByCounterparty(?array $legalEntityFilter = null): array { return []; }
            public function aggregateExpenseByCategoryType(\DateTimeImmutable $from, \DateTimeImmutable $to, string $categoryType, ?array $legalEntityFilter = null): array { return []; }
            public function sumSignedByWallet(int $walletId): int { return 0; }
            public function sumSignedByWalletInPeriod(int $walletId, \DateTimeImmutable $from, \DateTimeImmutable $to): int { return 0; }
            public function sumSignedByWalletsUpTo(?\DateTimeImmutable $asOf, ?int $walletId = null, ?int $projectId = null, ?array $legalEntityFilter = null, ?int $departmentId = null): array { return []; }
            public function aggregateSignedByWalletDateUpTo(\DateTimeImmutable $asOf, ?int $projectId = null, ?array $legalEntityFilter = null, ?int $departmentId = null): array { return []; }
            public function sumExpensesTotal(?int $categoryId, \DateTimeImmutable $from, \DateTimeImmutable $to, ?int $projectId = null, ?array $legalEntityFilter = null): int { return 0; }
            public function sumByTypeInPeriod(string $type, \DateTimeImmutable $from, \DateTimeImmutable $to, ?array $legalEntityFilter = null): int { return 0; }
        };
        $profile = new class implements \App\Module\Tax\Domain\Repository\TaxProfileRepositoryInterface {
            public function findById(int $id): ?\App\Module\Tax\Domain\Entity\TaxProfile { return null; }
            public function findAllActive(): array { return []; }
            public function findActive(): ?\App\Module\Tax\Domain\Entity\TaxProfile { return null; }
            public function findActiveForLegalEntity(?int $legalEntityId): ?\App\Module\Tax\Domain\Entity\TaxProfile { return null; }
            public function findActiveByScope(?int $legalEntityId): array { return []; }
            public function findFiltered(
                \App\Shared\Api\Pagination\PaginationParams $pagination,
                string $search,
                ?string $regime,
                ?string $status,
                ?int $legalEntityId,
                string $sort,
                string $order,
            ): \App\Shared\Api\Pagination\PaginatedResult { return \App\Shared\Api\Pagination\PaginatedResult::empty(); }
            public function save(\App\Module\Tax\Domain\Entity\TaxProfile $p): void {}
            public function delete(\App\Module\Tax\Domain\Entity\TaxProfile $p): void {}
        };
        $legalEntity = new class implements \App\Module\LegalEntity\Domain\Repository\LegalEntityRepositoryInterface {
            public function findById(int $id): ?\App\Module\LegalEntity\Domain\Entity\LegalEntity { return null; }
            public function findByName(string $name): ?\App\Module\LegalEntity\Domain\Entity\LegalEntity { return null; }
            public function findByInn(string $inn): ?\App\Module\LegalEntity\Domain\Entity\LegalEntity { return null; }
            public function findAll(?int $departmentId = null): array { return []; }
            public function findByIds(array $ids): array { return []; }
            public function findPage(\App\Shared\Api\Pagination\PaginationParams $params, ?string $status = null, ?array $allowedIds = null, ?string $search = null): \App\Shared\Api\Pagination\PaginatedResult { return \App\Shared\Api\Pagination\PaginatedResult::empty(); }
            public function save(\App\Module\LegalEntity\Domain\Entity\LegalEntity $legalEntity): void {}
            public function delete(\App\Module\LegalEntity\Domain\Entity\LegalEntity $legalEntity): void {}
        };
        $svc = new TaxService($tx, $profile, $legalEntity, $validator);
        $this->assertInstanceOf(TaxService::class, $svc);
    }
}
