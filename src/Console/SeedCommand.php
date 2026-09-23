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
use App\Module\Counterparty\Domain\Entity\Counterparty;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'db:seed',
    description: 'Seed default categories and counterparties',
)]
final class SeedCommand extends Command
{
    public function __construct(
        private readonly CategoryRepositoryInterface $categoryRepository,
        private readonly CounterpartyRepositoryInterface $counterpartyRepository,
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
}