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

namespace App\Module\SberStatement\Console;

use App\Module\SberStatement\Domain\Service\SberStatementSyncServiceInterface;
use DateTimeImmutable;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'sber:sync',
    description: 'Sync Sber statements into Finik transactions (default: last 7 days)',
)]
final class SberStatementSyncCommand extends Command
{
    public function __construct(
        private readonly SberStatementSyncServiceInterface $syncService,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('account-id', null, InputOption::VALUE_REQUIRED, 'Sber account id (default: all active accounts)')
            ->addOption('from', null, InputOption::VALUE_REQUIRED, 'Start date (Y-m-d)')
            ->addOption('to', null, InputOption::VALUE_REQUIRED, 'End date (Y-m-d)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $to = new DateTimeImmutable();
        $from = $to->modify('-7 days');

        $fromOption = $input->getOption('from');
        $toOption = $input->getOption('to');

        if ($fromOption !== null && $fromOption !== '') {
            $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', (string) $fromOption);
            if ($parsed === false) {
                $output->writeln('<error>Invalid --from date. Expected Y-m-d.</error>');

                return Command::FAILURE;
            }
            $from = $parsed;
        }

        if ($toOption !== null && $toOption !== '') {
            $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', (string) $toOption);
            if ($parsed === false) {
                $output->writeln('<error>Invalid --to date. Expected Y-m-d.</error>');

                return Command::FAILURE;
            }
            $to = $parsed;
        }

        $accountIdOption = $input->getOption('account-id');

        if ($accountIdOption !== null && $accountIdOption !== '') {
            $accountId = (int) $accountIdOption;
            $result = $this->syncService->syncAccount($accountId, $from, $to);

            $output->writeln(sprintf(
                '[account %d] %s: imported=%d skipped=%d',
                $accountId,
                $result->getStatus(),
                $result->getOperationsImported(),
                $result->getOperationsSkipped(),
            ));
        } else {
            foreach ($this->syncService->syncAllActive($from, $to) as $report) {
                $result = $report['result'];
                $output->writeln(sprintf(
                    '[account %d] %s: imported=%d skipped=%d',
                    $report['accountId'],
                    $result->getStatus(),
                    $result->getOperationsImported(),
                    $result->getOperationsSkipped(),
                ));
            }
        }

        return Command::SUCCESS;
    }
}