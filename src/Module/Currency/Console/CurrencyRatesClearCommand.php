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

namespace App\Module\Currency\Console;

use App\Module\Currency\Domain\Repository\CurrencyRateRepositoryInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Очистка справочника курсов: `php ./yii currency:rates:clear`.
 *
 * Используется в функциональных тестах; записи в `currency_rates` — производные
 * данные, их можно безопасно переимпортировать с ЦБ РФ.
 */
#[AsCommand(
    name: 'currency:rates:clear',
    description: 'Delete all currency rates',
)]
final class CurrencyRatesClearCommand extends Command
{
    public function __construct(
        private readonly CurrencyRateRepositoryInterface $rateRepository,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $this->rateRepository->deleteAll();
        $output->writeln('Currency rates cleared.');

        return Command::SUCCESS;
    }
}
