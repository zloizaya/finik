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
use App\Module\Transaction\Domain\Entity\Transaction;
use App\Module\Wallet\Domain\Entity\Wallet;
use App\Module\Wallet\Domain\Repository\WalletRepositoryInterface;
use Cycle\Database\DatabaseInterface;
use Cycle\ORM\EntityManagerInterface;
use DateTimeImmutable;
use DateTimeZone;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Генератор объёмных тестовых данных (~60k операций) для проверки производительности
 * отчётов. Все созданные сущности помечаются префиксом `perf:`/`PERF ` и удаляются
 * по `--clear`. Команда существует для нагрузочной проверки SQL-агрегации
 * отчётов; в штатной эксплуатации не используется.
 */
#[AsCommand(
    name: 'db:seed-perf',
    description: 'Generate/remove large perf dataset (transactions, wallets, categories)',
)]
final class SeedPerfCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly DatabaseInterface $database,
        private readonly WalletRepositoryInterface $walletRepository,
        private readonly CategoryRepositoryInterface $categoryRepository,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('count', null, InputOption::VALUE_REQUIRED, 'Number of transactions', '60000');
        $this->addOption('days', null, InputOption::VALUE_REQUIRED, 'Spread over days', '365');
        $this->addOption('clear', null, InputOption::VALUE_NONE, 'Remove perf dataset instead of creating');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if ($input->getOption('clear')) {
            return $this->clear($output);
        }

        $count = max(1, (int) $input->getOption('count'));
        $days = max(1, (int) $input->getOption('days'));

        mt_srand(42);

        [$wallets, $incomeCategories, $expenseCategories] = $this->fixtures($output);

        $start = new DateTimeImmutable('-' . $days . ' days', new DateTimeZone('UTC'));
        $created = 0;
        $now = (new DateTimeImmutable())->format('Y-m-d H:i:s');

        // Вставка большого объёма идёт через DBAL (а не ORM): EntityManager/
        // heap Cycle держит прокси и identity map, на 60k операциях это упирается
        // в лимит памяти CLI. Значения — только через placeholders, никакой
        // конкатенации данных в SQL.
        for ($i = 0; $i < $count; $i++) {
            $wallet = $wallets[mt_rand(0, count($wallets) - 1)];
            /** @var int $walletId */
            $walletId = $wallet->getId();
            $isIncome = mt_rand(1, 10) <= 4;
            $pool = $isIncome ? $incomeCategories : $expenseCategories;
            /** @var Category $category */
            $category = $pool[mt_rand(0, count($pool) - 1)];
            /** @var int $categoryId */
            $categoryId = $category->getId();
            $amount = mt_rand(10_00, 500_000_00);
            $date = $start->modify('+' . mt_rand(0, $days - 1) . ' days')->format('Y-m-d H:i:s');

            $this->database->insert('transactions')->values([
                'type' => $isIncome ? Transaction::TYPE_INCOME : Transaction::TYPE_EXPENSE,
                'amount' => $amount,
                'date' => $date,
                'description' => 'perf:' . bin2hex(random_bytes(4)),
                'wallet_id' => $walletId,
                'category_id' => $categoryId,
                'vat_included' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ])->run();

            $created++;

            if ($created % 5000 === 0) {
                $output->writeln("Inserted {$created}...");
            }
        }

        $output->writeln("Done: {$created} transactions.");

        return Command::SUCCESS;
    }

    private function clear(OutputInterface $output): int
    {
        // Удаление только тестовых строк через конструктор запросов Cycle DBAL:
        // без сырого SQL и без загрузки 60k операций в identity map ORM.
        $this->database->delete('transactions')
            ->where('description', 'LIKE', 'perf:%')
            ->run();
        $this->database->delete('wallet')
            ->where('name', 'LIKE', 'PERF %')
            ->run();
        $this->database->delete('category')
            ->where('name', 'LIKE', 'PERF %')
            ->run();

        $output->writeln('Perf dataset removed.');

        return Command::SUCCESS;
    }

    /**
     * @return array{0: list<Wallet>, 1: list<Category>, 2: list<Category>}
     */
    private function fixtures(OutputInterface $output): array
    {
        $wallets = [];

        foreach ([['PERF Касса RUB', 'RUB'], ['PERF Счёт USD', 'USD'], ['PERF Счёт EUR', 'EUR']] as [$name, $currency]) {
            $wallet = null;

            foreach ($this->walletRepository->findAll() as $candidate) {
                if ($candidate->getName() === $name) {
                    $wallet = $candidate;

                    break;
                }
            }

            if ($wallet === null) {
                $wallet = new Wallet($name, $currency);
                $this->entityManager->persist($wallet)->run();
                $this->entityManager->clean();
                $output->writeln("Created wallet {$name}");
            }

            $wallets[] = $wallet;
        }

        $incomeCategories = [];
        $expenseCategories = [];

        foreach (['PERF Выручка', 'PERF Прочее'] as $name) {
            $category = $this->categoryRepository->findByNameAndType($name, 'income');

            if ($category === null) {
                $category = new Category($name, 'income');
                $this->entityManager->persist($category)->run();
                $this->entityManager->clean();
            }

            $incomeCategories[] = $category;
        }

        foreach (['PERF Зарплата', 'PERF Аренда', 'PERF Закупка', 'PERF Маркетинг', 'PERF Прочее'] as $name) {
            $category = $this->categoryRepository->findByNameAndType($name, 'expense');

            if ($category === null) {
                $category = new Category($name, 'expense');
                $this->entityManager->persist($category)->run();
                $this->entityManager->clean();
            }

            $expenseCategories[] = $category;
        }

        return [$wallets, $incomeCategories, $expenseCategories];
    }
}
