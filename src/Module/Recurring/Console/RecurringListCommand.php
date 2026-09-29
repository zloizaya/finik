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

namespace App\Module\Recurring\Console;

use App\Module\Recurring\Domain\Service\RecurringServiceInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

use function count;
use function in_array;
use function sprintf;

#[AsCommand(
    name: 'recurring:list',
    description: 'List recurring rules (active by default)',
)]
final class RecurringListCommand extends Command
{
    public function __construct(
        private readonly RecurringServiceInterface $recurringService,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('all', null, InputOption::VALUE_NONE, 'List inactive rules too')
            ->addOption('frequency', null, InputOption::VALUE_REQUIRED, 'Filter by frequency (daily|weekly|monthly|quarterly|yearly)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $isActive = $input->getOption('all') ? null : true;
        $frequencyOption = $input->getOption('frequency');
        $frequency = $frequencyOption !== null && $frequencyOption !== ''
            ? (string) $frequencyOption
            : null;

        $rules = $this->recurringService->findAll($isActive, $frequency);

        if (count($rules) === 0) {
            $output->writeln('<info>No recurring rules found.</info>');
            return Command::SUCCESS;
        }

        foreach ($rules as $rule) {
            $frequency = $rule->getFrequency();
            $dayOfMonth = $rule->getDayOfMonth();
            $dayOfWeek = $rule->getDayOfWeek();
            if (in_array($frequency, ['monthly', 'quarterly', 'yearly'], true)) {
                $schedule = $dayOfMonth !== null
                    ? sprintf('day %d', $dayOfMonth)
                    : 'monthday';
            } elseif ($frequency === 'weekly') {
                $schedule = $dayOfWeek !== null
                    ? sprintf('weekday %d', $dayOfWeek)
                    : 'every interval week';
            } else {
                $schedule = 'every day';
            }

            $output->writeln(sprintf(
                '[%d] %s | %s x%d (%s) | start=%s end=%s next=%s | %s %s | %s',
                (int) $rule->getId(),
                $rule->getName(),
                $frequency,
                $rule->getInterval(),
                $schedule,
                $rule->getStartDate()->format('Y-m-d'),
                $rule->getEndDate()?->format('Y-m-d') ?? '-',
                $rule->getNextRunAt()->format('Y-m-d'),
                $rule->isActive() ? 'active' : 'inactive',
                $rule->isAutoCreate() ? 'autocreate' : 'manual',
                $rule->getTemplate()->getType() . ' ' . $rule->getTemplate()->getAmount(),
            ));
        }

        return Command::SUCCESS;
    }
}