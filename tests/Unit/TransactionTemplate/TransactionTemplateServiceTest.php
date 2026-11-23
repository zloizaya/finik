<?php

declare(strict_types=1);

namespace App\Tests\Unit\TransactionTemplate;

use App\Module\LegalEntity\Domain\Entity\UserLegalEntityAccess;
use App\Module\LegalEntity\Domain\Service\LegalEntityAccessServiceInterface;
use App\Module\Rbac\Domain\Service\RbacServiceInterface;
use App\Module\Transaction\Domain\Entity\Transaction;
use App\Module\Transaction\Domain\Service\TransactionServiceInterface;
use App\Module\Transaction\Domain\ValueObject\TransactionAnalytics;
use App\Module\Transaction\Domain\ValueObject\TransactionOrigin;
use App\Module\TransactionTemplate\Application\Service\TransactionTemplateService;
use App\Module\TransactionTemplate\Domain\Entity\TransactionTemplate;
use App\Module\TransactionTemplate\Domain\Exception\TransactionTemplateAccessDeniedException;
use App\Module\TransactionTemplate\Domain\Exception\TransactionTemplateInvalidTransferException;
use App\Module\TransactionTemplate\Domain\Exception\TransactionTemplateNameAlreadyExistsException;
use App\Module\TransactionTemplate\Domain\Exception\TransactionTemplateValidationException;
use App\Module\TransactionTemplate\Domain\Repository\TransactionTemplateRepositoryInterface;
use App\Module\Wallet\Domain\Entity\Wallet;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use Codeception\Test\Unit;
use DateTimeImmutable;

final class TransactionTemplateServiceTest extends Unit
{
    public function testCreateAppliesDefaults(): void
    {
        $repository = new FakeTransactionTemplateRepository();
        $service = $this->service($repository);

        $template = $service->create([
            'name' => '  Аренда  ',
            'type' => TransactionTemplate::TYPE_EXPENSE,
            'walletId' => 1,
            'amount' => 5000,
        ], 10);

        self::assertSame('Аренда', $template->getName());
        self::assertSame(TransactionTemplate::TYPE_EXPENSE, $template->getType());
        self::assertSame(5000, $template->getAmount());
        self::assertTrue($template->isVatIncluded());
        self::assertFalse($template->isShared());
        self::assertSame(10, $template->getCreatedBy());
        self::assertCount(1, $repository->saved);
    }

    public function testCreateRejectsDuplicateName(): void
    {
        $repository = new FakeTransactionTemplateRepository();
        $repository->duplicateName = true;
        $service = $this->service($repository);

        $this->expectException(TransactionTemplateNameAlreadyExistsException::class);

        $service->create([
            'name' => 'Аренда',
            'type' => TransactionTemplate::TYPE_EXPENSE,
            'walletId' => 1,
        ], 10);
    }

    public function testCreateRejectsInvalidTransfer(): void
    {
        $service = $this->service(new FakeTransactionTemplateRepository());

        $this->expectException(TransactionTemplateInvalidTransferException::class);

        $service->create([
            'name' => 'Перевод',
            'type' => TransactionTemplate::TYPE_TRANSFER,
            'walletId' => 1,
        ], 10);
    }

    public function testApplyMergesOverridesAndDefaultsDate(): void
    {
        $repository = new FakeTransactionTemplateRepository();
        $transactions = new FakeTransactionService();
        $template = $this->template(1, TransactionTemplate::TYPE_INCOME, 1, null, 4000);
        $repository->items[1] = $template;
        $service = $this->service($repository, $transactions);

        $transaction = $service->apply(1, ['amount' => 7000, 'categoryId' => 33], 1);

        self::assertSame('income', $transaction->getType());
        self::assertSame(7000, $transaction->getAmount());
        self::assertSame(1, $transactions->incomeCalls);
        self::assertCount(1, $transactions->calls);
        self::assertSame(7000, $transactions->calls[0]['amount']);
        self::assertSame(33, $transactions->calls[0]['categoryId']);
        self::assertSame((new DateTimeImmutable('today'))->format('Y-m-d'), $transaction->getDate()->format('Y-m-d'));
    }

    public function testApplyTransferIgnoresCategoryAndUsesToWalletOverride(): void
    {
        $repository = new FakeTransactionTemplateRepository();
        $transactions = new FakeTransactionService();
        $template = $this->template(2, TransactionTemplate::TYPE_TRANSFER, 1, 2, 9000);
        $repository->items[2] = $template;
        $service = $this->service($repository, $transactions);

        $transaction = $service->apply(2, [
            'toWalletId' => 5,
            'categoryId' => 77,
            'date' => '2031-04-05',
        ], 1);

        self::assertSame('expense', $transaction->getType());
        self::assertSame(9000, $transaction->getAmount());
        self::assertSame(1, $transactions->transferCalls);
        self::assertSame(5, $transactions->transferArguments['toWalletId'] ?? null);
        self::assertSame('2031-04-05', $transaction->getDate()->format('Y-m-d'));
    }

    public function testApplyRejectsTypeChange(): void
    {
        $repository = new FakeTransactionTemplateRepository();
        $repository->items[3] = $this->template(3, TransactionTemplate::TYPE_INCOME, 1);
        $service = $this->service($repository);

        $this->expectException(TransactionTemplateValidationException::class);

        $service->apply(3, ['type' => TransactionTemplate::TYPE_EXPENSE], 1);
    }

    public function testApplyRejectsMissingAmount(): void
    {
        $repository = new FakeTransactionTemplateRepository();
        $repository->items[4] = $this->template(4, TransactionTemplate::TYPE_EXPENSE, 1);
        $service = $this->service($repository);

        $this->expectException(TransactionTemplateValidationException::class);

        $service->apply(4, [], 1);
    }

    public function testForeignPrivateTemplateIsDenied(): void
    {
        $repository = new FakeTransactionTemplateRepository();
        $repository->items[5] = $this->template(5, TransactionTemplate::TYPE_INCOME, 1, null, 1000, 99);
        $service = $this->service($repository);

        $this->expectException(TransactionTemplateAccessDeniedException::class);

        $service->findById(5, 1);
    }

    public function testAdminCanAccessForeignTemplate(): void
    {
        $repository = new FakeTransactionTemplateRepository();
        $repository->items[6] = $this->template(6, TransactionTemplate::TYPE_INCOME, 1, null, 1000, 99);
        $service = $this->service($repository, rbac: new FakeRbacService(true));

        self::assertSame(6, $service->findById(6, 1)->getId());
    }

    public function testSharedTemplateInAccessibleLegalEntityIsAvailable(): void
    {
        $repository = new FakeTransactionTemplateRepository();
        $template = $this->template(7, TransactionTemplate::TYPE_INCOME, 1, null, 1000, 99);
        $template->changeShared(true);
        $template->changeLegalEntity(4);
        $repository->items[7] = $template;
        $service = $this->service($repository, legalAccess: new FakeLegalEntityAccessService([4]));

        self::assertSame(7, $service->findById(7, 1)->getId());
    }

    private function service(
        FakeTransactionTemplateRepository $repository,
        ?FakeTransactionService $transactions = null,
        ?FakeRbacService $rbac = null,
        ?FakeLegalEntityAccessService $legalAccess = null,
    ): TransactionTemplateService {
        return new TransactionTemplateService(
            $repository,
            $transactions ?? new FakeTransactionService(),
            $legalAccess ?? new FakeLegalEntityAccessService(null),
            $rbac ?? new FakeRbacService(false),
        );
    }

    private function template(
        int $id,
        string $type,
        int $walletId,
        ?int $toWalletId = null,
        ?int $amount = null,
        int $createdBy = 1,
    ): TransactionTemplate {
        $template = new TransactionTemplate(
            'Шаблон ' . $id,
            $type,
            $createdBy,
            $walletId,
            $toWalletId,
            null,
            null,
            null,
            $amount,
        );
        $property = new \ReflectionProperty(TransactionTemplate::class, 'id');
        $property->setValue($template, $id);

        return $template;
    }
}

final class FakeTransactionTemplateRepository implements TransactionTemplateRepositoryInterface
{
    /** @var array<int, TransactionTemplate> */
    public array $items = [];
    /** @var list<TransactionTemplate> */
    public array $saved = [];
    public bool $duplicateName = false;

    public function findById(int $id): ?TransactionTemplate
    {
        return $this->items[$id] ?? null;
    }

    public function findWithDeleted(int $id): ?TransactionTemplate
    {
        return $this->findById($id);
    }

    public function findAllForUser(int $userId, ?array $legalEntityIds): array
    {
        return array_values($this->items);
    }

    public function findPage(
        PaginationParams $params,
        ?string $type = null,
        ?string $search = null,
        bool $activeOnly = true,
            ?int $departmentId = null,
    ): PaginatedResult {
        return new PaginatedResult([], 0, $params->page, $params->perPage);
    }

    public function findByNameForUser(string $name, int $createdBy, ?int $legalEntityId): ?TransactionTemplate
    {
        return $this->duplicateName ? reset($this->items) ?: new TransactionTemplate($name, 'income', $createdBy) : null;
    }

    public function save(TransactionTemplate $template): void
    {
        $this->saved[] = $template;
    }

    public function delete(TransactionTemplate $template): void
    {
        $template->markDeleted();
    }
}

final class FakeTransactionService implements TransactionServiceInterface
{
    public array $calls = [];
    public array $transferArguments = [];
    public int $incomeCalls = 0;
    public int $transferCalls = 0;

    public function findById(int $id): ?Transaction { return null; }
    public function findWithDeleted(int $id): ?Transaction { return null; }
    public function findAll(bool $includeDeleted = false, ?int $departmentId = null): array { return []; }
    public function findPage(
        PaginationParams $params,
        ?int $walletId = null,
        ?string $type = null,
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null,
        ?int $projectId = null,
        bool $includeDeleted = false,
        array|null $allowedWalletIds = null,
        array|null $legalEntityFilter = null,
            ?int $departmentId = null,
        ?int $amountFrom = null,
        ?int $amountTo = null,
        ?int $categoryId = null,
        ?int $counterpartyId = null,
        ?int $employeeId = null,
    ): PaginatedResult { return new PaginatedResult([], 0, 1, 50); }
    public function findByWallet(int $walletId, bool $includeDeleted = false): array { return []; }
    public function findByPeriod(DateTimeImmutable $from, DateTimeImmutable $to, bool $includeDeleted = false): array { return []; }
    public function findByWalletAndPeriod(int $walletId, DateTimeImmutable $from, DateTimeImmutable $to, bool $includeDeleted = false): array { return []; }

    public function createIncome(
        int $walletId,
        int $amount,
        DateTimeImmutable $date,
        ?int $categoryId = null,
        ?string $description = null,
        ?int $vatRate = null,
        ?int $counterpartyId = null,
        bool $vatIncluded = true,
        ?int $projectId = null,
        ?TransactionAnalytics $analytics = null,
        ?int $departmentId = null,
        ?TransactionOrigin $origin = null,
    ): Transaction {
        $this->incomeCalls++;
        $this->calls[] = ['amount' => $amount, 'categoryId' => $categoryId, 'templateAmount' => $amount];

        return new Transaction('income', $amount, $date, new Wallet('W', 'RUB'), null, $description, null, $counterpartyId, $projectId);
    }

    public function createExpense(
        int $walletId,
        int $amount,
        DateTimeImmutable $date,
        ?int $categoryId = null,
        ?string $description = null,
        ?int $vatRate = null,
        ?int $counterpartyId = null,
        bool $vatIncluded = true,
        ?int $projectId = null,
        ?TransactionAnalytics $analytics = null,
        ?int $departmentId = null,
        ?TransactionOrigin $origin = null,
    ): Transaction {
        return new Transaction('expense', $amount, $date, new Wallet('W', 'RUB'), null, $description, null, $counterpartyId, $projectId);
    }

    public function transfer(
        int $fromWalletId,
        int $toWalletId,
        int $amount,
        DateTimeImmutable $date,
        ?string $description = null,
        ?int $toAmount = null,
        ?int $rate = null,
        ?TransactionOrigin $origin = null,
    ): array {
        $this->transferCalls++;
        $this->transferArguments = ['fromWalletId' => $fromWalletId, 'toWalletId' => $toWalletId];

        return [
            new Transaction('expense', $amount, $date, new Wallet('A', 'RUB'), null, $description),
            new Transaction('income', $amount, $date, new Wallet('B', 'RUB'), null, $description),
        ];
    }

    public function update(
        int $id,
        ?int $amount = null,
        ?DateTimeImmutable $date = null,
        ?string $description = null,
        ?int $vatRate = null,
        ?bool $vatIncluded = null,
        ?int $projectId = null,
        bool $replaceProject = false,
        ?TransactionAnalytics $analytics = null,
        ?int $departmentId = null,
    ): void {}
    public function changeCategory(int $id, ?int $categoryId): void {}
    public function delete(int $id): void {}
    public function restore(int $id): void {}
}

final class FakeRbacService implements RbacServiceInterface
{
    public function __construct(private readonly bool $admin) {}

    public function sync(): int { return 0; }
    public function getRoles(): array { return []; }
    public function getRole(string $name): array|null { return null; }
    public function getPermissionNames(): array { return []; }
    public function getPermissionsByUser(string $userId): array { return []; }
    public function createRole(
        string $name,
        string $description,
        array $permissions,
        array $walletIds = [],
        array $budgetIds = [],
    ): array { return $this->role($name, $description, $permissions); }
    public function updateRole(
        string $name,
        string|null $description,
        array|null $permissions,
        array|null $walletIds = null,
        array|null $budgetIds = null,
    ): array { return $this->role($name, $description ?? '', $permissions ?? []); }
    public function deleteRole(string $name): void {}
    public function assignRole(string $roleName, string $userId): void {}
    public function revokeRole(string $roleName, string $userId): void {}
    public function getRolesByUser(string $userId): array { return []; }
    public function userHasPermission(string $userId, string $permissionName): bool { return false; }
    public function userHasAnyRole(string $userId, array $roles): bool { return $this->admin; }
    public function getAllowedResourceIds(string $userId, string $resourceType): array|null { return null; }

    /** @param list<string> $permissions */
    private function role(string $name, string $description, array $permissions): array
    {
        return [
            'name' => $name,
            'description' => $description,
            'permissions' => $permissions,
            'walletIds' => [],
            'budgetIds' => [],
            'userCount' => 0,
            'system' => false,
        ];
    }
}

final class FakeLegalEntityAccessService implements LegalEntityAccessServiceInterface
{
    /** @param list<int>|null $ids */
    public function __construct(private readonly ?array $ids) {}

    public function accessibleIds(string $userId): ?array { return $this->ids; }
    public function listAccess(int $legalEntityId): array { return []; }
    public function grant(int $legalEntityId, int $userId): UserLegalEntityAccess { throw new \LogicException('not used'); }
    public function revoke(int $legalEntityId, int $userId): void {}
}
