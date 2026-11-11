<?php

declare(strict_types=1);

namespace App\Tests\Unit\Accounting\Support;

use App\Module\Accounting\Application\Service\AccountingPeriodService;
use App\Module\Accounting\Application\Service\AccountingRuleService;
use App\Module\Accounting\Application\Service\AccountService;
use App\Module\Accounting\Application\Service\PostingService;
use App\Module\Accounting\Domain\Entity\Account;
use App\Module\Accounting\Domain\Entity\AccountingRule;
use App\Module\Accounting\Domain\Enum\AccountingEventType;
use App\Module\Accounting\Domain\Enum\AccountType;
use Cycle\Database\DatabaseInterface;

/**
 * Общая обвязка unit-тестов Accounting: in-memory репозитории, счета и правила.
 */
trait PostingFixture
{
    private InMemoryAccountRepository $accounts;
    private InMemoryAccountingEntryRepository $entries;
    private InMemoryAccountingPeriodRepository $periods;
    private InMemoryAccountingRuleRepository $rules;
    private RecordingAuditService $audit;
    private PostingService $postingService;
    private AccountingPeriodService $periodService;
    private AccountingRuleService $ruleService;
    private AccountService $accountService;

    protected function setUpAccounting(): void
    {
        $this->accounts = new InMemoryAccountRepository();
        $this->entries = new InMemoryAccountingEntryRepository();
        $this->periods = new InMemoryAccountingPeriodRepository();
        $this->rules = new InMemoryAccountingRuleRepository();
        $this->audit = new RecordingAuditService();

        $database = $this->createMock(DatabaseInterface::class);
        $database->method('transaction')->willReturnCallback(
            static fn(callable $callback): mixed => $callback(),
        );

        $this->postingService = new PostingService(
            $this->entries,
            $this->rules,
            $this->accounts,
            $this->periods,
            $this->audit,
            $database,
        );
        $this->periodService = new AccountingPeriodService($this->periods, $this->entries, $this->audit);
        $this->ruleService = new AccountingRuleService($this->rules, $this->accounts, $this->audit);
        $this->accountService = new AccountService($this->accounts, $this->audit);

        $this->seedAccounts();
        $this->seedRules();
    }

    private function seedAccounts(): void
    {
        $definitions = [
            '50' => ['Касса', AccountType::Asset],
            '51' => ['Расчётные счета', AccountType::Asset],
            '60' => ['Расчёты с поставщиками и подрядчиками', AccountType::Liability],
            '62.01' => ['Расчёты с покупателями и заказчиками', AccountType::Asset],
            '62.02' => ['Авансы полученные', AccountType::Liability],
            '68.02' => ['Расчёты по НДС', AccountType::Liability],
            '90.01' => ['Выручка', AccountType::Income],
            '90.03' => ['НДС', AccountType::Expense],
            '91' => ['Прочие доходы и расходы', AccountType::Income],
            '99' => ['Прибыли и убытки', AccountType::Equity],
        ];

        foreach ($definitions as $code => [$name, $type]) {
            $this->accounts->save(new Account((string) $code, $name, $type));
        }
    }

    private function seedRules(): void
    {
        $this->rules->save(new AccountingRule(
            AccountingEventType::InvoiceCreated,
            $this->accountId('62.01'),
            $this->accountId('90.01'),
            vatAccountId: $this->accountId('68.02'),
            vatRateBp: 2000,
            applyVat: false,
        ));
        $this->rules->save(new AccountingRule(
            AccountingEventType::InvoicePaymentRegistered,
            $this->accountId('51'),
            $this->accountId('62.01'),
        ));
        $this->rules->save(new AccountingRule(
            AccountingEventType::DealWon,
            $this->accountId('62.01'),
            $this->accountId('90.01'),
            isActive: false,
        ));
        $this->rules->save(new AccountingRule(
            AccountingEventType::DealLost,
            $this->accountId('91'),
            $this->accountId('62.01'),
            isActive: false,
        ));
    }

    private function accountId(string $code): int
    {
        $account = $this->accounts->findByCode($code);
        if ($account === null || $account->getId() === null) {
            throw new \RuntimeException('Account not seeded: ' . $code);
        }

        return $account->getId();
    }
}
