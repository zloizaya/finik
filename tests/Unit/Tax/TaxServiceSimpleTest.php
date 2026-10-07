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
            public function findAll(bool $includeDeleted = false): array { return []; }
            public function save(\App\Module\Transaction\Domain\Entity\Transaction $tx): void {}
            public function delete(\App\Module\Transaction\Domain\Entity\Transaction $tx): void {}
            public function findByWallet(int $walletId, bool $includeDeleted = false): array { return []; }
            public function findByWalletUpTo(int $walletId, \DateTimeImmutable $asOf): array { return []; }
            public function findByTypeAndDateRange(string $type, \DateTimeImmutable $from, \DateTimeImmutable $to): array { return []; }
            public function countByWallet(int $walletId): int { return 0; }
            public function findByWalletPaged(int $walletId, PaginationParams $params): PaginatedResult { return PaginatedResult::empty(); }
            public function findAllPaged(array $criteria = [], array $order = [], ?PaginationParams $params = null): PaginatedResult { return PaginatedResult::empty(); }
            public function findPage(PaginationParams $params, ?int $walletId = null, ?string $type = null, ?DateTimeImmutable $from = null, ?DateTimeImmutable $to = null, ?int $projectId = null, bool $includeDeleted = false, array|null $allowedWalletIds = null): PaginatedResult { return PaginatedResult::empty(); }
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
            public function aggregatePeriodTotals(\DateTimeImmutable $from, \DateTimeImmutable $to, ?int $projectId = null): array { return []; }
            public function aggregatePeriodVat(\DateTimeImmutable $from, \DateTimeImmutable $to): array { return []; }
            public function sumSignedByWallet(int $walletId): int { return 0; }
            public function sumSignedByWalletInPeriod(int $walletId, \DateTimeImmutable $from, \DateTimeImmutable $to): int { return 0; }
            public function sumSignedByWalletsUpTo(?\DateTimeImmutable $asOf, ?int $walletId = null, ?int $projectId = null): array { return []; }
            public function aggregateSignedByWalletDateUpTo(\DateTimeImmutable $asOf, ?int $projectId = null): array { return []; }
            public function sumExpensesTotal(?int $categoryId, \DateTimeImmutable $from, \DateTimeImmutable $to, ?int $projectId = null): int { return 0; }
            public function sumByTypeInPeriod(string $type, \DateTimeImmutable $from, \DateTimeImmutable $to): int { return 0; }
        };
        $profile = new class implements \App\Module\Tax\Domain\Repository\TaxProfileRepositoryInterface {
            public function findById(int $id): ?\App\Module\Tax\Domain\Entity\TaxProfile { return null; }
            public function findAllActive(): array { return []; }
            public function findActive(): ?\App\Module\Tax\Domain\Entity\TaxProfile { return null; }
            public function save(\App\Module\Tax\Domain\Entity\TaxProfile $p): void {}
            public function delete(\App\Module\Tax\Domain\Entity\TaxProfile $p): void {}
        };
        $svc = new TaxService($tx, $profile, $validator);
        $this->assertInstanceOf(TaxService::class, $svc);
    }
}
