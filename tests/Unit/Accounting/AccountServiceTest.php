<?php

declare(strict_types=1);

namespace App\Tests\Unit\Accounting;

use App\Module\Accounting\Domain\Enum\AccountType;
use App\Module\Accounting\Domain\Exception\AccountingConflictException;
use App\Module\Accounting\Domain\Exception\AccountingNotFoundException;
use App\Module\Accounting\Domain\Exception\AccountingValidationException;
use App\Tests\Unit\Accounting\Support\PostingFixture;
use Codeception\Test\Unit;

final class AccountServiceTest extends Unit
{
    use PostingFixture;

    protected function _before(): void
    {
        $this->setUpAccounting();
    }

    public function testCreateAccount(): void
    {
        $account = $this->accountService->create([
            'code' => '76.01',
            'name' => 'Расчёты с разными дебиторами',
            'accountType' => 'asset',
        ], 1);

        $this->assertNotNull($account->getId());
        $this->assertSame('76.01', $account->getCode());
        $this->assertSame(AccountType::Asset, $account->getAccountType());
        $this->assertTrue($account->isActive());
    }

    public function testCreateRejectsDuplicateCode(): void
    {
        $this->expectException(AccountingConflictException::class);
        $this->accountService->create([
            'code' => '62.01',
            'name' => 'Дубликат',
            'accountType' => 'asset',
        ]);
    }

    public function testCreateRejectsUnknownAccountType(): void
    {
        $this->expectException(AccountingValidationException::class);
        $this->accountService->create([
            'code' => '77',
            'name' => 'Неизвестный тип',
            'accountType' => 'unknown',
        ]);
    }

    public function testUpdateChangesNameAndActivity(): void
    {
        $account = $this->accounts->findByCode('50');
        $this->assertNotNull($account);

        $updated = $this->accountService->update((int) $account->getId(), [
            'name' => 'Касса (новая)',
            'isActive' => false,
        ], 2);

        $this->assertSame('Касса (новая)', $updated->getName());
        $this->assertFalse($updated->isActive());
    }

    public function testUpdateRejectsParentCycle(): void
    {
        $parent = $this->accounts->findByCode('62.01');
        $child = $this->accounts->findByCode('62.02');
        $this->assertNotNull($parent);
        $this->assertNotNull($child);

        $parent->changeParent((int) $child->getId());
        $child->changeParent((int) $parent->getId());

        $this->expectException(AccountingValidationException::class);
        $this->accountService->update((int) $parent->getId(), ['parentId' => (int) $child->getId()]);
    }

    public function testDeleteRejectsAccountInUse(): void
    {
        $account = $this->accounts->findByCode('62.01');
        $this->assertNotNull($account);
        $this->accounts->usage[(int) $account->getId()] = 3;

        $this->expectException(AccountingConflictException::class);
        $this->accountService->delete((int) $account->getId());
    }

    public function testDeleteUnusedAccount(): void
    {
        $account = $this->accounts->findByCode('50');
        $this->assertNotNull($account);
        $id = (int) $account->getId();

        $this->accountService->delete($id);

        $this->assertNull($this->accounts->findById($id));
    }

    public function testFindByIdThrowsWhenMissing(): void
    {
        $this->expectException(AccountingNotFoundException::class);
        $this->accountService->findById(999);
    }
}
