<?php

declare(strict_types=1);

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as published
 * by the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

namespace App\Console;

use App\Environment;
use App\Module\Budget\Domain\Service\BudgetServiceInterface;
use App\Module\Category\Domain\Entity\Category;
use App\Module\Category\Domain\Repository\CategoryRepositoryInterface;
use App\Module\Contract\Domain\Repository\ContractRepositoryInterface;
use App\Module\Contract\Domain\Service\ContractServiceInterface;
use App\Module\Counterparty\Domain\Entity\Counterparty;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\DocumentFlow\Domain\Entity\DocumentRequirement;
use App\Module\DocumentFlow\Domain\Repository\DocumentRequirementRepositoryInterface;
use App\Module\Fund\Domain\Entity\Fund;
use App\Module\Fund\Domain\Repository\FundRepositoryInterface;
use App\Module\Fund\Domain\Service\FundServiceInterface;
use App\Module\Tax\Domain\Entity\TaxCalendarRule;
use App\Module\Tax\Domain\Enum\TaxObligationKind;
use App\Module\Tax\Domain\Enum\TaxPeriodicity;
use App\Module\Tax\Domain\Repository\TaxCalendarRuleRepositoryInterface;
use App\Module\Currency\Domain\Entity\CurrencyRate;
use App\Module\Currency\Domain\Repository\CurrencyRateRepositoryInterface;
use App\Module\Invoice\Domain\Enum\InvoiceKind;
use App\Module\Invoice\Domain\Repository\InvoiceRepositoryInterface;
use App\Module\Invoice\Domain\Service\InvoiceServiceInterface;
use App\Module\LegalEntity\Domain\Entity\LegalEntity;
use App\Module\LegalEntity\Domain\Repository\LegalEntityRepositoryInterface;
use App\Module\PaymentSchedule\Domain\Repository\ScheduledPaymentRepositoryInterface;
use App\Module\PaymentSchedule\Domain\Service\ScheduledPaymentServiceInterface;
use App\Module\Tax\Domain\Enum\TaxRegime;
use App\Module\Transaction\Domain\Repository\TransactionRepositoryInterface;
use App\Module\Transaction\Domain\Service\TransactionServiceInterface;
use App\Module\Wallet\Domain\Entity\Wallet;
use App\Module\Wallet\Domain\Repository\WalletRepositoryInterface;
use DateTimeImmutable;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'db:seed',
    description: 'Seed demo data: categories, counterparties, contracts, invoices, legal entity, wallets, rates, transactions, budgets, scheduled payments',
)]
final class SeedCommand extends Command
{
    private const LEGAL_ENTITY_NAME = 'ООО Финик';

    public function __construct(
        private readonly CategoryRepositoryInterface $categoryRepository,
        private readonly CounterpartyRepositoryInterface $counterpartyRepository,
        private readonly ContractServiceInterface $contractService,
        private readonly InvoiceServiceInterface $invoiceService,
        private readonly ContractRepositoryInterface $contractRepository,
        private readonly InvoiceRepositoryInterface $invoiceRepository,
        private readonly LegalEntityRepositoryInterface $legalEntityRepository,
        private readonly WalletRepositoryInterface $walletRepository,
        private readonly CurrencyRateRepositoryInterface $currencyRateRepository,
        private readonly TransactionRepositoryInterface $transactionRepository,
        private readonly TransactionServiceInterface $transactionService,
        private readonly BudgetServiceInterface $budgetService,
        private readonly ScheduledPaymentRepositoryInterface $scheduledPaymentRepository,
        private readonly ScheduledPaymentServiceInterface $scheduledPaymentService,
        private readonly DocumentRequirementRepositoryInterface $documentRequirements,
        private readonly TaxCalendarRuleRepositoryInterface $taxCalendarRules,
        private readonly FundRepositoryInterface $fundRepository,
        private readonly FundServiceInterface $fundService,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        // REPORT #16: демо-данные только для dev/test — в prod команда отказывает.
        if (Environment::isProd()) {
            $output->writeln('<error>db:seed is dev/test only.</error>');

            return Command::FAILURE;
        }

        $trees = [
            'expense' => [
                'Продукты питания',
                'Транспорт',
                'Аренда',
                'Зарплата',
                'Налоги',
                'Связь и интернет',
                'Закупка товаров',
                'Прочие расходы',
            ],
            'income' => [
                'Выручка от реализации',
                'Прочие доходы',
            ],
            // Выплаты собственнику (этап P4): расходные операции особым типом —
            // их агрегирует дашборд собственника, в P&L они не считаются расходом.
            Category::TYPE_DIVIDEND => [
                'Дивиденды',
            ],
        ];

        $created = 0;

        foreach ($trees as $type => $names) {
            foreach ($names as $categoryName) {
                if ($this->categoryRepository->findByNameAndType($categoryName, $type) !== null) {
                    continue;
                }

                $this->categoryRepository->save(new Category($categoryName, $type));
                $created++;
            }
        }

        $output->writeln(\sprintf('Seed categories: %d created', $created));

        $counterpartyCreated = $this->seedCounterparties();

        $output->writeln(\sprintf('Seed counterparties: %d created', $counterpartyCreated));

        $contractCreated = $this->seedContracts();

        $output->writeln(\sprintf('Seed contracts: %d created', $contractCreated));

        $invoiceCreated = $this->seedInvoices();

        $output->writeln(\sprintf('Seed invoices: %d created', $invoiceCreated));

        $output->writeln(\sprintf('Seed legal entities: %d created', $this->seedLegalEntities()));
        $output->writeln(\sprintf('Seed wallets: %d created', $this->seedWallets()));
        $output->writeln(\sprintf('Seed funds: %d created', $this->seedFunds()));
        $output->writeln(\sprintf('Seed currency rates: %d created', $this->seedCurrencyRates()));
        $output->writeln(\sprintf('Seed transactions: %d created', $this->seedTransactions()));
        $output->writeln(\sprintf('Seed rates for history: %d created', $this->seedCurrencyRatesForHistory()));
        $output->writeln(\sprintf('Seed budgets: %d created', $this->seedBudgets()));
        $output->writeln(\sprintf('Seed scheduled payments: %d created', $this->seedScheduledPayments()));
        $output->writeln(\sprintf('Seed document requirements: %d created', $this->seedDocumentRequirements()));
        $output->writeln(\sprintf('Seed tax calendar rules: %d created', $this->seedTaxCalendarRules()));

        return Command::SUCCESS;
    }

    private function seedTaxCalendarRules(): int
    {
        $rules = [];
        foreach (TaxRegime::cases() as $regime) {
            $rules[] = [$regime, TaxObligationKind::UsnAdvance, TaxPeriodicity::Quarterly, 1, 28, 'УСН: авансовые платежи (упрощённо)'];
            $rules[] = [$regime, TaxObligationKind::UsnYear, TaxPeriodicity::Yearly, 3, 28, 'УСН: годовой налог (упрощённо)'];
            $rules[] = [$regime, TaxObligationKind::Ndfl, TaxPeriodicity::Monthly, 1, 28, 'НДФЛ (упрощённо)'];
            $rules[] = [$regime, TaxObligationKind::Insurance, TaxPeriodicity::Monthly, 1, 28, 'Страховые взносы (упрощённо)'];
        }
        $rules[] = [TaxRegime::PATENT, TaxObligationKind::Patent, TaxPeriodicity::Quarterly, 1, 28, 'Патент (упрощённо)'];
        $rules[] = [TaxRegime::OSNO, TaxObligationKind::OsnoVat, TaxPeriodicity::Quarterly, 1, 25, 'НДС (упрощённо)'];
        $rules[] = [TaxRegime::OSNO, TaxObligationKind::OsnoProfit, TaxPeriodicity::Quarterly, 1, 28, 'Налог на прибыль (упрощённо)'];

        $created = 0;
        foreach ($rules as [$regime, $kind, $periodicity, $offset, $day, $note]) {
            $exists = false;
            foreach ($this->taxCalendarRules->findByRegime($regime) as $existing) {
                if ($existing->getKind() === $kind && $existing->getPeriodicity() === $periodicity) {
                    $exists = true;
                    break;
                }
            }
            if ($exists) {
                continue;
            }
            $this->taxCalendarRules->save(new TaxCalendarRule($regime, $kind, $periodicity, $offset, $day, true, $note));
            $created++;
        }

        return $created;
    }

    private function seedDocumentRequirements(): int
    {
        $fields = [
            'number' => 'Номер документа',
            'issued_at' => 'Дата документа',
            'counterparty_id' => 'Контрагент',
            'amount' => 'Сумма',
            'currency' => 'Валюта',
            'attachments' => 'Вложения (минимум одно)',
            'signatures' => 'Подписи',
        ];
        $created = 0;
        foreach (['upd', 'torg12', 'ttn'] as $kind) {
            $existing = [];
            foreach ($this->documentRequirements->findByKind($kind) as $requirement) {
                $existing[$requirement->getField()] = true;
            }
            $sort = 0;
            foreach ($fields as $field => $label) {
                if (isset($existing[$field])) {
                    $sort++;
                    continue;
                }
                $this->documentRequirements->save(new DocumentRequirement($kind, $field, $label, true, $sort++));
                $created++;
            }
        }

        return $created;
    }

    private function seedCounterparties(): int
    {
        $counterparties = [
            ['name' => 'ООО Ромашка', 'inn' => '7701234567', 'accountNumber' => '40702810100000000001', 'bankName' => 'ПАО Сбербанк', 'bik' => '044525225'],
            ['name' => 'ИП Иванов Иван Иванович', 'inn' => '775123456789'],
            ['name' => 'ПАО Газпром', 'inn' => '7736050003'],
            ['name' => 'ООО ТехноСнаб', 'inn' => '5003123456', 'accountNumber' => '40702810300000000002', 'bankName' => 'АО Альфа-Банк', 'bik' => '044525593'],
            ['name' => 'АО СтройМатериалы', 'inn' => '5006123456'],
        ];

        $created = 0;

        foreach ($counterparties as $item) {
            if ($this->counterpartyRepository->findByInn($item['inn']) !== null) {
                continue;
            }

            $this->counterpartyRepository->save(
                new Counterparty(
                    null,
                    $item['name'],
                    $item['inn'],
                    null,
                    null,
                    $item['accountNumber'] ?? null,
                    $item['bankName'] ?? null,
                    $item['bik'] ?? null,
                ),
            );
            $created++;
        }

        return $created;
    }

    private function seedContracts(): int
    {
        $today = new DateTimeImmutable('today');

        $contracts = [
            [
                'number' => 'Д-2026-001',
                'inn' => '7701234567',
                'signedAt' => '-8 months',
                'validFrom' => '-8 months',
                'validTo' => '+4 months',
                'amount' => 120000000,
                'subject' => 'Поставка офисной мебели',
                'active' => true,
            ],
            [
                'number' => 'Д-2026-002',
                'inn' => '7736050003',
                'signedAt' => '-6 months',
                'validFrom' => '-6 months',
                'validTo' => '+6 months',
                'amount' => 500000000,
                'subject' => 'Аренда складских помещений',
                'active' => true,
            ],
            [
                'number' => 'Д-2026-003',
                'inn' => '5003123456',
                'signedAt' => '-2 months',
                'validFrom' => '-2 months',
                'validTo' => null,
                'amount' => 35000000,
                'subject' => 'Сервисное обслуживание оборудования',
                'active' => false,
            ],
        ];

        $created = 0;

        foreach ($contracts as $item) {
            $counterpartyId = $this->counterpartyRepository->findByInn($item['inn'])?->getId();
            if ($counterpartyId === null) {
                continue;
            }

            if ($this->contractRepository->existsNumber($counterpartyId, $item['number'])) {
                continue;
            }

            $contract = $this->contractService->create(
                $item['number'],
                $counterpartyId,
                $today->modify($item['signedAt']),
                $today->modify($item['validFrom']),
                $item['validTo'] === null ? null : $today->modify($item['validTo']),
                $item['amount'],
                'RUB',
                $item['subject'],
                null,
            );

            if ($item['active']) {
                $this->contractService->activate((int) $contract->getId());
            }

            $created++;
        }

        return $created;
    }

    private function seedInvoices(): int
    {
        $today = new DateTimeImmutable('today');

        $invoices = [
            [
                'number' => 'С-2026-001',
                'inn' => '7701234567',
                'contract' => 'Д-2026-001',
                'kind' => InvoiceKind::RECEIVABLE,
                'issuedAt' => '-30 days',
                'dueAt' => '-5 days',
                'amount' => 25000000,
                'description' => 'Оплата за поставленную мебель',
                'send' => true,
            ],
            [
                'number' => 'С-2026-002',
                'inn' => '7736050003',
                'contract' => 'Д-2026-002',
                'kind' => InvoiceKind::RECEIVABLE,
                'issuedAt' => '-12 days',
                'dueAt' => '+18 days',
                'amount' => 120000000,
                'description' => 'Аренда склада за квартал',
                'send' => true,
            ],
            [
                'number' => 'С-2026-003',
                'inn' => '5003123456',
                'contract' => 'Д-2026-003',
                'kind' => InvoiceKind::PAYABLE,
                'issuedAt' => '-18 days',
                'dueAt' => '+12 days',
                'amount' => 4500000,
                'description' => 'Обслуживание оборудования',
                'send' => true,
            ],
            [
                'number' => 'С-2026-004',
                'inn' => '5006123456',
                'contract' => null,
                'kind' => InvoiceKind::RECEIVABLE,
                'issuedAt' => '-3 days',
                'dueAt' => '+27 days',
                'amount' => 8900000,
                'description' => 'Поставка стройматериалов',
                'send' => false,
            ],
        ];

        $created = 0;

        foreach ($invoices as $item) {
            $counterpartyId = $this->counterpartyRepository->findByInn($item['inn'])?->getId();
            if ($counterpartyId === null) {
                continue;
            }

            if ($this->invoiceRepository->existsNumber($counterpartyId, $item['number'])) {
                continue;
            }

            $contractId = $item['contract'] === null
                ? null
                : $this->findContractId($counterpartyId, $item['contract']);

            $invoice = $this->invoiceService->create(
                $item['number'],
                $counterpartyId,
                $item['kind']->value,
                $today->modify($item['issuedAt']),
                $item['amount'],
                $today->modify($item['dueAt']),
                $contractId,
                'RUB',
                $item['description'],
            );

            if ($item['send']) {
                $this->invoiceService->send((int) $invoice->getId());
            }

            $created++;
        }

        return $created;
    }


    private function seedLegalEntities(): int
    {
        if ($this->legalEntityRepository->findByName(self::LEGAL_ENTITY_NAME) !== null) {
            return 0;
        }

        $this->legalEntityRepository->save(new LegalEntity(
            name: self::LEGAL_ENTITY_NAME,
            inn: '7700000001',
            kpp: '770001001',
            taxRegime: TaxRegime::USN_INCOME->value,
            taxRate: 6,
            currency: 'RUB',
        ));

        return 1;
    }

    private function seedWallets(): int
    {
        $legalEntityId = $this->legalEntityRepository->findByName(self::LEGAL_ENTITY_NAME)?->getId();

        $wallets = [
            ['name' => 'Основной счёт', 'currency' => 'RUB'],
            ['name' => 'Резервный фонд', 'currency' => 'RUB'],
            ['name' => 'Расчётный счёт (USD)', 'currency' => 'USD'],
        ];

        $existing = [];
        foreach ($this->walletRepository->findAll() as $wallet) {
            $existing[] = $wallet->getName();
        }

        $created = 0;

        foreach ($wallets as $item) {
            if (in_array($item['name'], $existing, true)) {
                continue;
            }

            $this->walletRepository->save(new Wallet($item['name'], $item['currency'], true, $legalEntityId));
            $created++;
        }

        return $created;
    }

    private function seedFunds(): int
    {
        $legalEntityId = $this->legalEntityRepository->findByName(self::LEGAL_ENTITY_NAME)?->getId();

        $existing = [];
        foreach ($this->fundRepository->findAll() as $fund) {
            $existing[\mb_strtolower($fund->getName())] = $fund;
        }

        $definitions = [
            [
                'name' => 'Резервный фонд',
                'description' => 'Подушка безопасности на 6 месяцев расходов.',
                'targetAmount' => 200_000_000,
                'sortOrder' => 10,
            ],
            [
                'name' => 'Фонд развития',
                'description' => 'Инвестиции в продукты и оборудование.',
                'targetAmount' => 100_000_000,
                'sortOrder' => 20,
            ],
            [
                'name' => 'Отпускной фонд',
                'description' => 'Резерв на отпускные выплаты.',
                'targetAmount' => null,
                'sortOrder' => 30,
            ],
        ];

        $created = 0;
        /** @var array<string, Fund> $funds */
        $funds = [];

        foreach ($definitions as $definition) {
            $key = \mb_strtolower($definition['name']);
            $fund = $existing[$key] ?? null;

            if ($fund === null) {
                $fund = $this->fundService->createFund([
                    ...$definition,
                    'legalEntityId' => $legalEntityId,
                    'isActive' => true,
                ]);
                $created++;
            }

            $funds[$definition['name']] = $fund;
        }

        $allocations = [
            ['fund' => 'Резервный фонд', 'amount' => 50_000_000, 'description' => 'Первоначальное пополнение', 'date' => '-3 months'],
            ['fund' => 'Резервный фонд', 'amount' => 15_000_000, 'description' => 'Ежемесячное пополнение', 'date' => '-1 month'],
            ['fund' => 'Фонд развития', 'amount' => 30_000_000, 'description' => 'Первоначальное пополнение', 'date' => '-2 months'],
            ['fund' => 'Отпускной фонд', 'amount' => 8_000_000, 'description' => 'Первоначальное пополнение', 'date' => '-2 months'],
            ['fund' => 'Отпускной фонд', 'amount' => -2_000_000, 'description' => 'Выплата отпускных', 'date' => '-2 weeks'],
        ];

        foreach ($allocations as $allocation) {
            $fund = $funds[$allocation['fund']];
            $fundId = $fund->getId();

            if ($fundId === null) {
                continue;
            }

            $exists = false;
            foreach ($this->fundService->listAllocations($fundId) as $existingAllocation) {
                if ($existingAllocation->getDescription() === $allocation['description']) {
                    $exists = true;
                    break;
                }
            }

            if ($exists) {
                continue;
            }

            $this->fundService->allocate(
                $fundId,
                $allocation['amount'],
                new DateTimeImmutable($allocation['date']),
                $allocation['description'],
                0,
            );
        }

        return $created;
    }

    private function seedCurrencyRates(): int
    {
        $today = new DateTimeImmutable('today');
        // Минорные единицы: 9500 = 95,00 ₽ за 1 USD, 10450 = 104,50 ₽ за 1 EUR.
        $rates = ['USD' => 9500, 'EUR' => 10450];

        $created = 0;

        foreach ($rates as $currency => $rate) {
            $latest = $this->currencyRateRepository->findLatest($currency, 'RUB', $today);
            if ($latest !== null && $latest->getRateDate() >= $today->modify('-7 days')) {
                continue;
            }

            if ($this->currencyRateRepository->findByPairAndDate($currency, 'RUB', $today) !== null) {
                continue;
            }

            $this->currencyRateRepository->save(new CurrencyRate($currency, 'RUB', $rate, $today));
            $created++;
        }

        return $created;
    }

    /**
     * Демо-история операций за 6 месяцев (доходы, расходы, переводы).
     *
     * Идемпотентность: сеется только в БД без операций — повторный запуск
     * db:seed пропускает историю. Суммы/даты фиксированы (детерминизм).
     */
    /**
     * Курсы на каждую дату валютных операций демо-истории.
     *
     * Один курс на сегодня (seedCurrencyRates) не покрывает прошлые даты:
     * выборка курса — `rate_date <= date`, поэтому операции раньше сегодняшнего
     * дня давали warnings `currency_rate_unavailable` и ломали отчёты, ожидающие
     * `warnings: []` (LegalEntity-консолидация, балансовый отчёт MultiCurrencyCest).
     * Идемпотентно: дата с существующим курсом пропускается.
     */
    private function seedCurrencyRatesForHistory(): int
    {
        // Те же фиксированные курсы, что и в seedCurrencyRates (детерминизм, без сети).
        $rates = ['USD' => 9500, 'EUR' => 10450];
        $created = 0;

        foreach ($this->transactionRepository->findAll() as $transaction) {
            $currency = $transaction->getWallet()->getCurrency();
            if (!isset($rates[$currency])) {
                continue;
            }

            $date = $transaction->getDate();
            if ($this->currencyRateRepository->findByPairAndDate($currency, 'RUB', $date) !== null) {
                continue;
            }

            $this->currencyRateRepository->save(new CurrencyRate($currency, 'RUB', $rates[$currency], $date));
            $created++;
        }

        return $created;
    }

    private function seedTransactions(): int
    {
        if ($this->transactionRepository->findAll() !== []) {
            return 0;
        }

        $mainWalletId = $this->findWalletId('Основной счёт');
        $reserveWalletId = $this->findWalletId('Резервный фонд');
        $usdWalletId = $this->findWalletId('Расчётный счёт (USD)');

        if ($mainWalletId === null || $reserveWalletId === null || $usdWalletId === null) {
            return 0;
        }

        $today = new DateTimeImmutable('today');
        $firstOfMonth = $today->modify('first day of this month');

        $revenueId = $this->findCategoryId('Выручка от реализации', 'income');
        $miscIncomeId = $this->findCategoryId('Прочие доходы', 'income');
        $rentId = $this->findCategoryId('Аренда', 'expense');
        $salaryId = $this->findCategoryId('Зарплата', 'expense');
        $groceriesId = $this->findCategoryId('Продукты питания', 'expense');
        $transportId = $this->findCategoryId('Транспорт', 'expense');
        $connectionId = $this->findCategoryId('Связь и интернет', 'expense');
        $taxesId = $this->findCategoryId('Налоги', 'expense');
        $purchaseId = $this->findCategoryId('Закупка товаров', 'expense');
        $miscExpenseId = $this->findCategoryId('Прочие расходы', 'expense');

        $romashkaId = $this->findCounterpartyId('7701234567');
        $technoId = $this->findCounterpartyId('5003123456');

        // Индекс i: 0 — самый старый месяц (−5), 5 — текущий.
        $revenueMonthly = [68400000, 71200000, 75600000, 79800000, 84500000, 91300000];
        $purchasesMonthly = [8600000, 9200000, 7800000, 11400000, 9700000, 12300000];
        $groceriesMonthly = [
            [1850000, 1470000],
            [1930000, 1520000],
            [1780000, 1440000],
            [2050000, 1610000],
            [2140000, 1580000],
            [2260000, 1690000],
        ];
        $transportMonthly = [
            [480000, 350000],
            [520000, 370000],
            [460000, 340000],
            [550000, 390000],
            [510000, 360000],
            [580000, 410000],
        ];

        $created = 0;

        for ($i = 0; $i < 6; $i++) {
            $month = $firstOfMonth->modify(\sprintf('-%d months', 5 - $i));

            // Выручка двумя платежами (60 % / 40 %).
            $revenue = $revenueMonthly[$i];
            $revenueParts = [intdiv($revenue * 60, 100), $revenue - intdiv($revenue * 60, 100)];
            $revenueDays = [5, 20];
            $revenueDescriptions = ['Оплата по договору Д-2026-001', 'Отгрузка продукции по договору'];

            foreach ($revenueParts as $k => $amount) {
                $date = $this->dayOfMonth($month, $revenueDays[$k]);
                if ($date > $today) {
                    continue;
                }
                $this->transactionService->createIncome(
                    $mainWalletId,
                    $amount,
                    $date,
                    $revenueId,
                    $revenueDescriptions[$k],
                    null,
                    $romashkaId,
                );
                $created++;
            }

            // Постоянные расходы месяца: [день, сумма, категория, описание, контрагент].
            $expenses = [
                [1, 5000000, $rentId, 'Аренда офиса', null],
                [3, 250000, $connectionId, 'Интернет и связь', null],
                [8, $groceriesMonthly[$i][0], $groceriesId, 'Закупка продуктов для офиса', null],
                [10, 12000000, $salaryId, 'Зарплата (аванс)', null],
                [12, $transportMonthly[$i][0], $transportId, 'Расходы на транспорт', null],
                [18, $purchasesMonthly[$i], $purchaseId, 'Закупка товаров', $technoId],
                [22, $groceriesMonthly[$i][1], $groceriesId, 'Закупка продуктов для офиса', null],
                [25, 12000000, $salaryId, 'Зарплата (окончательный расчёт)', null],
                [26, $transportMonthly[$i][1], $transportId, 'Расходы на транспорт', null],
                [27, 650000, $miscExpenseId, 'Хозяйственные расходы', null],
            ];

            if ($i % 3 === 0) {
                $expenses[] = [20, 4500000, $taxesId, 'Налог УСН за квартал', null];
            }

            foreach ($expenses as [$day, $amount, $categoryId, $description, $counterpartyId]) {
                if ($categoryId === null) {
                    continue;
                }
                $date = $this->dayOfMonth($month, $day);
                if ($date > $today) {
                    continue;
                }
                $this->transactionService->createExpense(
                    $mainWalletId,
                    $amount,
                    $date,
                    $categoryId,
                    $description,
                    null,
                    $counterpartyId,
                );
                $created++;
            }
        }

        // Мультивалютный пример: поступление в USD на валютный кошелёк.
        $usdDate = $this->dayOfMonth($firstOfMonth->modify('-5 months'), 10);
        if ($usdDate <= $today && $miscIncomeId !== null) {
            $this->transactionService->createIncome(
                $usdWalletId,
                200000,
                $usdDate,
                $miscIncomeId,
                'Поступление от экспортного контрагента (USD)',
            );
            $created++;
        }

        // Переводы в резерв (последние два месяца).
        foreach ([[-1, 10000000], [0, 7500000]] as [$monthsBack, $amount]) {
            $date = $this->dayOfMonth($firstOfMonth->modify(\sprintf('-%d months', $monthsBack)), 15);
            if ($date > $today) {
                continue;
            }
            $this->transactionService->transfer(
                $mainWalletId,
                $reserveWalletId,
                $amount,
                $date,
                'Пополнение резервного фонда',
            );
            $created += 2;
        }

        return $created;
    }

    private function seedBudgets(): int
    {
        $firstOfMonth = (new DateTimeImmutable('today'))->modify('first day of this month');
        $lastOfMonth = $firstOfMonth->modify('last day of this month');

        $budgets = [
            ['category' => 'Аренда', 'limit' => 5500000],
            ['category' => 'Продукты питания', 'limit' => 4000000],
            ['category' => 'Транспорт', 'limit' => 1000000],
        ];

        $existing = $this->budgetService->findAll();
        $created = 0;

        foreach ($budgets as $item) {
            $categoryId = $this->findCategoryId($item['category'], 'expense');
            if ($categoryId === null) {
                continue;
            }

            $duplicate = false;
            foreach ($existing as $budget) {
                if (
                    $budget->getPeriodStart()->format('Y-m') === $firstOfMonth->format('Y-m')
                    && $budget->getCategory()?->getId() === $categoryId
                ) {
                    $duplicate = true;
                    break;
                }
            }
            if ($duplicate) {
                continue;
            }

            $this->budgetService->create($item['limit'], $firstOfMonth, $lastOfMonth, 80, $categoryId);
            $created++;
        }

        return $created;
    }

    private function seedScheduledPayments(): int
    {
        $today = new DateTimeImmutable('today');
        $mainWalletId = $this->findWalletId('Основной счёт');
        if ($mainWalletId === null) {
            return 0;
        }

        $gazpromId = $this->findCounterpartyId('7736050003');

        $payments = [
            ['due' => '+5 days', 'direction' => 'out', 'amount' => 5000000, 'category' => 'Аренда', 'counterparty' => null, 'description' => 'Аренда офиса за месяц'],
            ['due' => '+8 days', 'direction' => 'out', 'amount' => 250000, 'category' => 'Связь и интернет', 'counterparty' => null, 'description' => 'Интернет и связь'],
            ['due' => '+18 days', 'direction' => 'in', 'amount' => 120000000, 'category' => null, 'counterparty' => '7736050003', 'description' => 'Оплата по счёту С-2026-002'],
            ['due' => '+20 days', 'direction' => 'out', 'amount' => 4500000, 'category' => 'Налоги', 'counterparty' => null, 'description' => 'Налог УСН за квартал'],
        ];

        $existingDescriptions = [];
        foreach ($this->scheduledPaymentRepository->findAll() as $payment) {
            $existingDescriptions[] = $payment->getDescription();
        }

        $created = 0;

        foreach ($payments as $item) {
            if (in_array($item['description'], $existingDescriptions, true)) {
                continue;
            }

            $categoryId = $item['category'] === null ? null : $this->findCategoryId($item['category'], 'expense');
            $counterpartyId = $item['counterparty'] === null ? null : $this->findCounterpartyId($item['counterparty']);
            if ($item['counterparty'] === '7736050003') {
                $counterpartyId = $gazpromId;
            }

            $this->scheduledPaymentService->create(
                dueDate: $today->modify($item['due']),
                amount: $item['amount'],
                direction: $item['direction'],
                counterpartyId: $counterpartyId,
                walletId: $mainWalletId,
                categoryId: $categoryId,
                description: $item['description'],
            );
            $created++;
        }

        return $created;
    }

    private function findWalletId(string $name): ?int
    {
        foreach ($this->walletRepository->findAll() as $wallet) {
            if ($wallet->getName() === $name) {
                return $wallet->getId();
            }
        }

        return null;
    }

    private function findCategoryId(string $name, string $type): ?int
    {
        return $this->categoryRepository->findByNameAndType($name, $type)?->getId();
    }

    private function findCounterpartyId(string $inn): ?int
    {
        return $this->counterpartyRepository->findByInn($inn)?->getId();
    }

    private function dayOfMonth(DateTimeImmutable $month, int $day): DateTimeImmutable
    {
        return $month->setDate((int) $month->format('Y'), (int) $month->format('n'), $day);
    }

    private function findContractId(int $counterpartyId, string $number): ?int
    {
        foreach ($this->contractRepository->findByCounterparty($counterpartyId) as $contract) {
            if ($contract->getNumber() === $number) {
                return $contract->getId();
            }
        }

        return null;
    }
}