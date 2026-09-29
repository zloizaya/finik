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
use DateTimeImmutable;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

use function ctype_digit;
use function explode;
use function is_array;
use function sprintf;
use function trim;

/**
 * Обработка правил повторов: создаёт транзакции по шаблону для всех правил
 * с next_run_at <= asOf и сдвигает next_run_at. Идемпотентно.
 */
#[AsCommand(
    name: 'recurring:run',
    description: 'Create transactions for due recurring rules (idempotent)',
)]
final class RecurringRunCommand extends Command
{
    public function __construct(
        private readonly RecurringServiceInterface $recurringService,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption(
            'as-of',
            null,
            InputOption::VALUE_REQUIRED,
            'Process dates up to this date (Y-m-d, default: today)',
        );
        $this->addOption(
            'rule',
            null,
            InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY,
            'Process only these rule ids (repeatable or comma-separated)',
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

        /** @var array<array-key, mixed> $ruleOption */
        $ruleOption = is_array($input->getOption('rule')) ? $input->getOption('rule') : [];
        $ruleIds = $this->parseRuleIds($ruleOption);
        if ($ruleIds === []) {
            $output->writeln('<error>Invalid --rule value. Expected rule id(s) as integers.</error>');
            return Command::FAILURE;
        }

        $result = $this->recurringService->runDue($asOf, $ruleIds);

        $output->writeln(sprintf(
            'Recurring rules processed up to %s: due=%d created=%d deactivated=%d',
            $asOf->format('Y-m-d'),
            $result->rulesDue,
            $result->transactionsCreated,
            $result->rulesDeactivated,
        ));

        return Command::SUCCESS;
    }

    /**
     * @param array<mixed> $option
     *
     * @return list<int>|null null — фильтр не задан (обработать все правила).
     */
    private function parseRuleIds(array $option): ?array
    {
        $ids = [];
        foreach ($option as $value) {
            foreach (explode(',', (string) $value) as $part) {
                $part = trim($part);
                if ($part === '') {
                    continue;
                }
                if (!ctype_digit($part)) {
                    return [];
                }
                $ids[] = (int) $part;
            }
        }

        return $ids === [] ? null : $ids;
    }
}