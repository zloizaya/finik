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

namespace App\Module\Notification\Console;

use App\Module\Notification\Domain\Service\NotificationScanServiceInterface;
use DateTimeImmutable;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

use function sprintf;

/**
 * Периодические события (`contract.expiring`, `balance.low`) — cron.
 * Скан только публикует события; уведомления создаются по совпавшим правилам
 * и не дублируются, пока данные не изменились (троттлинг по dedupe-ключу).
 */
#[AsCommand(
    name: 'notification:scan',
    description: 'Emit periodic business events for notification rules',
)]
final class NotificationScanCommand extends Command
{
    public function __construct(
        private readonly NotificationScanServiceInterface $scanService,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption(
                'as-of',
                null,
                InputOption::VALUE_REQUIRED,
                'Reference date (Y-m-d, default: today)',
            )
            ->addOption(
                'contract-days',
                null,
                InputOption::VALUE_REQUIRED,
                'Expiring contracts horizon in days (default: 30)',
            )
            ->addOption(
                'skip-balances',
                null,
                InputOption::VALUE_NONE,
                'Skip balance.low scan',
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $asOf = new DateTimeImmutable();
        $asOfOption = $input->getOption('as-of');
        if ($asOfOption !== null && $asOfOption !== '') {
            $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', (string) $asOfOption);
            if ($parsed === false) {
                $output->writeln('<error>Invalid --as-of date. Expected Y-m-d.</error>');
                return Command::FAILURE;
            }
            $asOf = $parsed;
        }

        $daysAhead = 30;
        $daysOption = $input->getOption('contract-days');
        if ($daysOption !== null && $daysOption !== '') {
            $daysAhead = (int) $daysOption;
            if ($daysAhead < 1 || $daysAhead > 365) {
                $output->writeln('<error>Invalid --contract-days value. Expected 1..365.</error>');
                return Command::FAILURE;
            }
        }

        $contracts = $this->scanService->scanExpiringContracts($asOf, $daysAhead);
        $balances = 0;
        if (!$input->getOption('skip-balances')) {
            $balances = $this->scanService->scanLowBalances($asOf);
        }

        $output->writeln(sprintf(
            'Events emitted as of %s: contract.expiring=%d balance.low=%d',
            $asOf->format('Y-m-d'),
            $contracts,
            $balances,
        ));

        return Command::SUCCESS;
    }
}
