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

namespace App\Module\Job\Console;

use App\Module\Job\Domain\Service\JobServiceInterface;
use DateInterval;
use DateTimeImmutable;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

use function is_numeric;
use function sprintf;

/**
 * Housekeeping очереди: удаляет завершённые задачи (done/failed) старше
 * указанного срока. Ожидающие и выполняющиеся задачи не трогаются.
 */
#[AsCommand(
    name: 'queue:purge',
    description: 'Delete finished jobs older than the retention period',
)]
final class QueuePurgeCommand extends Command
{
    private const DEFAULT_DAYS = 30;
    private const MAX_DAYS = 3650;

    public function __construct(
        private readonly JobServiceInterface $jobService,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption(
            'older-than',
            null,
            InputOption::VALUE_REQUIRED,
            'Retention period in days (default: 30, max 3650)',
        );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $rawDays = $input->getOption('older-than');
        $days = self::DEFAULT_DAYS;

        if ($rawDays !== null && $rawDays !== '') {
            if (!is_numeric($rawDays) || (int) $rawDays < 1 || (int) $rawDays > self::MAX_DAYS) {
                $output->writeln(sprintf('<error>Invalid --older-than value. Expected 1..%d.</error>', self::MAX_DAYS));
                return Command::FAILURE;
            }

            $days = (int) $rawDays;
        }

        $before = (new DateTimeImmutable())->sub(new DateInterval('P' . $days . 'D'));
        $deleted = $this->jobService->purge($before);

        $output->writeln(sprintf('Jobs purged (older than %s): %d', $before->format('Y-m-d H:i:s'), $deleted));

        return Command::SUCCESS;
    }
}
