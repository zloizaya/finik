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

use App\Module\Category\Domain\Entity\Category;
use App\Module\Category\Domain\Repository\CategoryRepositoryInterface;
use App\Module\Contract\Domain\Repository\ContractRepositoryInterface;
use App\Module\Contract\Domain\Service\ContractServiceInterface;
use App\Module\Counterparty\Domain\Entity\Counterparty;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\Invoice\Domain\Enum\InvoiceKind;
use App\Module\Invoice\Domain\Repository\InvoiceRepositoryInterface;
use App\Module\Invoice\Domain\Service\InvoiceServiceInterface;
use DateTimeImmutable;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'db:seed',
    description: 'Seed default categories, counterparties, contracts and invoices',
)]
final class SeedCommand extends Command
{
    public function __construct(
        private readonly CategoryRepositoryInterface $categoryRepository,
        private readonly CounterpartyRepositoryInterface $counterpartyRepository,
        private readonly ContractServiceInterface $contractService,
        private readonly InvoiceServiceInterface $invoiceService,
        private readonly ContractRepositoryInterface $contractRepository,
        private readonly InvoiceRepositoryInterface $invoiceRepository,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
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

        return Command::SUCCESS;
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