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

namespace App\Module\Payroll\Console;

use App\Module\Payroll\Domain\Repository\EmployeeRepositoryInterface;
use App\Module\Payroll\Domain\Repository\PayrollPaymentRepositoryInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Техническая команда: жёстко удаляет все начисления ФОТ и карточки сотрудников.
 * Выплаченное начисление удалить через API нельзя (409), а массовый расчёт и
 * отчёты считают по всей таблице — подчистка общей тестовой БД делается здесь
 * (как `asset:clear` и `counterparty:clear`).
 */
#[AsCommand(
    name: 'payroll:clear',
    description: 'Delete all payroll payments and employees (test helper)',
)]
final class PayrollClearCommand extends Command
{
    public function __construct(
        private readonly PayrollPaymentRepositoryInterface $paymentRepository,
        private readonly EmployeeRepositoryInterface $employeeRepository,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $this->paymentRepository->deleteAll();
        $this->employeeRepository->deleteAll();
        $output->writeln('Payroll payments and employees cleared.');

        return Command::SUCCESS;
    }
}
