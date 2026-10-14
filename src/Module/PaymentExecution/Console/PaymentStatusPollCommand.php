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

namespace App\Module\PaymentExecution\Console;

use App\Module\PaymentExecution\Domain\Service\PaymentExecutionServiceInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

use function max;
use function min;
use function sprintf;

/**
 * Опрос статусов платежей, переданных в банк через bank_api
 * (провайдеры с поддержкой `supportsPaymentStatusPoll`).
 */
#[AsCommand(
    name: 'payment:status:poll',
    description: 'Poll bank payment statuses for non-final PaymentSubmission records',
)]
final class PaymentStatusPollCommand extends Command
{
    public function __construct(
        private readonly PaymentExecutionServiceInterface $execution,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('limit', null, InputOption::VALUE_REQUIRED, 'Сколько платежей опросить', '100');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $limit = max(1, min(1000, (int) $input->getOption('limit')));

        $updated = $this->execution->pollStatuses($limit);

        $output->writeln(sprintf('Обновлено статусов: %d', $updated));

        return Command::SUCCESS;
    }
}
