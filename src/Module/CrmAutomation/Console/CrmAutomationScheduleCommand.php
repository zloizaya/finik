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

use App\Module\CrmAutomation\Domain\Service\CrmAutomationSchedulerInterface;
use DateTimeImmutable;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

use function sprintf;

/**
 * Генерация периодических запусков `schedule.daily|weekly|monthly`.
 *
 * Идемпотентна по `(ruleId, periodKey)`: повторный запуск в тот же период
 * не создаёт дублей. `--date` удобен для тестов и ручного переигрывания.
 */
#[AsCommand(
    name: 'crm-automation:schedule',
    description: 'Enqueue CRM automation schedule.daily|weekly|monthly rules (idempotent)',
)]
final class CrmAutomationScheduleCommand extends Command
{
    public function __construct(
        private readonly CrmAutomationSchedulerInterface $scheduler,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('date', null, InputOption::VALUE_REQUIRED, 'Moment to evaluate (default: now)')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Do not enqueue jobs');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $rawDate = $input->getOption('date');
        $now = is_string($rawDate) && $rawDate !== ''
            ? new DateTimeImmutable($rawDate)
            : new DateTimeImmutable();

        $result = $this->scheduler->schedule($now, (bool) $input->getOption('dry-run'));

        $output->writeln(sprintf(
            'CRM automation schedule: processed=%d enqueued=%d skipped=%d errors=%d',
            $result['processed'],
            $result['enqueued'],
            $result['skipped'],
            count($result['errors']),
        ));

        foreach ($result['errors'] as $error) {
            $output->writeln(sprintf('  rule %d: %s', $error['ruleId'], $error['message']));
        }

        return Command::SUCCESS;
    }
}
