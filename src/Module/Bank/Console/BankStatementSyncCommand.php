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

namespace App\Module\Bank\Console;

use App\Module\Bank\Domain\Service\BankStatementSyncServiceInterface;
use DateTimeImmutable;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

use function sprintf;

#[AsCommand(
    name: 'bank:statement:sync',
    description: 'Sync bank statements into Finik transactions (default: last 7 days)',
)]
final class BankStatementSyncCommand extends Command
{
    public function __construct(
        private readonly BankStatementSyncServiceInterface $syncService,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('connection-id', null, InputOption::VALUE_REQUIRED, 'Bank connection id (default: all active connections)')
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

        $connectionIdOption = $input->getOption('connection-id');

        if ($connectionIdOption !== null && $connectionIdOption !== '') {
            $connectionId = (int) $connectionIdOption;
            $result = $this->syncService->syncConnection($connectionId, $from, $to);

            $output->writeln(sprintf(
                '[connection %d] %s: imported=%d skipped=%d',
                $connectionId,
                $result->getStatus(),
                $result->getOperationsImported(),
                $result->getOperationsSkipped(),
            ));
        } else {
            foreach ($this->syncService->syncAllActive($from, $to) as $report) {
                $result = $report['result'];
                $output->writeln(sprintf(
                    '[connection %d] %s: imported=%d skipped=%d',
                    $report['connectionId'],
                    $result->getStatus(),
                    $result->getOperationsImported(),
                    $result->getOperationsSkipped(),
                ));
            }
        }

        return Command::SUCCESS;
    }
}