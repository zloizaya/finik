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

use App\Module\Notification\Domain\Service\NotificationProcessorInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

use function sprintf;

/**
 * Доставка отложенных уведомлений (cron). Идемпотентно: обрабатываются только
 * записи в статусе pending, повторный запуск без новых записей ничего не делает.
 */
#[AsCommand(
    name: 'notification:process',
    description: 'Deliver pending notifications',
)]
final class NotificationProcessCommand extends Command
{
    public function __construct(
        private readonly NotificationProcessorInterface $processor,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption(
            'limit',
            null,
            InputOption::VALUE_REQUIRED,
            'Maximum notifications to process (default: 100)',
        );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $limit = 100;
        $limitOption = $input->getOption('limit');
        if ($limitOption !== null && $limitOption !== '') {
            $limit = (int) $limitOption;
            if ($limit < 1 || $limit > 1000) {
                $output->writeln('<error>Invalid --limit value. Expected 1..1000.</error>');
                return Command::FAILURE;
            }
        }

        $result = $this->processor->process($limit);

        $output->writeln(sprintf(
            'Notifications processed: total=%d sent=%d failed=%d',
            $result->processed,
            $result->sent,
            $result->failed,
        ));

        return Command::SUCCESS;
    }
}
