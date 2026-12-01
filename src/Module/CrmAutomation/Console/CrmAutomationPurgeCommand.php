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

namespace App\Module\CrmAutomation\Console;

use App\Module\CrmAutomation\Domain\Repository\CrmAutomationDraftRepositoryInterface;
use App\Module\CrmAutomation\Domain\Repository\CrmAutomationIdempotencyRepositoryInterface;
use App\Module\CrmAutomation\Domain\Repository\CrmAutomationScheduleRunRepositoryInterface;
use DateTimeImmutable;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

use function sprintf;

/**
 * Housekeeping автоматизации: черновики конструктора (TTL 30 дней),
 * ключи идемпотентности и старые факты расписаний.
 */
#[AsCommand(
    name: 'crm-automation:purge',
    description: 'Purge old CRM automation drafts, idempotency keys and schedule facts',
)]
final class CrmAutomationPurgeCommand extends Command
{
    public function __construct(
        private readonly CrmAutomationDraftRepositoryInterface $drafts,
        private readonly CrmAutomationIdempotencyRepositoryInterface $idempotency,
        private readonly CrmAutomationScheduleRunRepositoryInterface $scheduleRuns,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('draft-days', null, InputOption::VALUE_REQUIRED, 'Draft TTL in days', '30')
            ->addOption('idempotency-days', null, InputOption::VALUE_REQUIRED, 'Idempotency TTL in days', '30')
            ->addOption('schedule-days', null, InputOption::VALUE_REQUIRED, 'Schedule facts TTL in days', '365');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $draftDays = max(1, (int) $input->getOption('draft-days'));
        $idempotencyDays = max(1, (int) $input->getOption('idempotency-days'));
        $scheduleDays = max(1, (int) $input->getOption('schedule-days'));

        $drafts = $this->drafts->deleteOlderThan(new DateTimeImmutable('-' . $draftDays . ' days'));
        $keys = $this->idempotency->deleteOlderThan(new DateTimeImmutable('-' . $idempotencyDays . ' days'));
        $schedule = $this->scheduleRuns->deleteOlderThan(new DateTimeImmutable('-' . $scheduleDays . ' days'));

        $output->writeln(sprintf(
            'CRM automation purge: drafts=%d idempotency=%d schedule=%d',
            $drafts,
            $keys,
            $schedule,
        ));

        return Command::SUCCESS;
    }
}
