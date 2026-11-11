<?php

declare(strict_types=1);

namespace App\Tests\Unit\Accounting;

use App\Module\Accounting\Domain\Enum\AccountingEventType;
use App\Module\Accounting\Domain\Exception\AccountingNotFoundException;
use App\Module\Accounting\Domain\Exception\AccountingValidationException;
use App\Tests\Unit\Accounting\Support\PostingFixture;
use Codeception\Test\Unit;

final class AccountingRuleServiceTest extends Unit
{
    use PostingFixture;

    protected function _before(): void
    {
        $this->setUpAccounting();
    }

    public function testUpdateChangesAccountsAndVatSettings(): void
    {
        $rule = $this->rules->findByEventType(AccountingEventType::InvoiceCreated);
        $this->assertNotNull($rule);

        $updated = $this->ruleService->update((int) $rule->getId(), [
            'debitAccountId' => $this->accountId('62.02'),
            'creditAccountId' => $this->accountId('90.01'),
            'vatAccountId' => $this->accountId('68.02'),
            'vatRateBp' => 1000,
            'applyVat' => true,
            'isActive' => true,
        ], 3);

        $this->assertSame($this->accountId('62.02'), $updated->getDebitAccountId());
        $this->assertSame(1000, $updated->getVatRateBp());
        $this->assertTrue($updated->isApplyVat());
        $this->assertTrue($updated->isActive());
    }

    public function testApplyVatRequiresAccountAndRate(): void
    {
        $rule = $this->rules->findByEventType(AccountingEventType::InvoiceCreated);
        $this->assertNotNull($rule);

        $this->expectException(AccountingValidationException::class);
        $this->ruleService->update((int) $rule->getId(), [
            'applyVat' => true,
            'vatAccountId' => null,
            'vatRateBp' => null,
        ]);
    }

    public function testUpdateRejectsUnknownAccount(): void
    {
        $rule = $this->rules->findByEventType(AccountingEventType::InvoiceCreated);
        $this->assertNotNull($rule);

        $this->expectException(AccountingNotFoundException::class);
        $this->ruleService->update((int) $rule->getId(), ['debitAccountId' => 999]);
    }

    public function testUpdateRejectsInactiveAccount(): void
    {
        $rule = $this->rules->findByEventType(AccountingEventType::InvoiceCreated);
        $this->assertNotNull($rule);

        $account = $this->accounts->findByCode('62.01');
        $this->assertNotNull($account);
        $account->deactivate();

        $this->expectException(AccountingValidationException::class);
        $this->ruleService->update((int) $rule->getId(), ['debitAccountId' => $this->accountId('62.01')]);
    }

    public function testVatRateMustBeWithinBounds(): void
    {
        $rule = $this->rules->findByEventType(AccountingEventType::InvoiceCreated);
        $this->assertNotNull($rule);

        $this->expectException(AccountingValidationException::class);
        $this->ruleService->update((int) $rule->getId(), ['vatRateBp' => 10_001]);
    }

    public function testFindByEventTypeThrowsForMissingRule(): void
    {
        $this->expectException(AccountingNotFoundException::class);
        $this->ruleService->findByEventType(AccountingEventType::Manual);
    }
}
