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

use App\Module\Job\Domain\Enum\JobType;
use App\Module\Job\Domain\Service\JobServiceInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

use function array_filter;
use function array_map;
use function count;
use function explode;
use function in_array;
use function is_string;
use function max;
use function min;
use function sprintf;
use function trim;
use function usleep;

/**
 * Воркер очереди: выполняет готовые задачи (`pending` с подошедшим `available_at`).
 *
 * Запускается по расписанию (cron/systemd timer) либо в фоне: с `--watch`
 * процесс не завершается и polls очередь с паузой `--sleep` секунд.
 * Задачи выполняются в порядке `available_at`, `id`; ошибка уходит в retry.
 */
#[AsCommand(
    name: 'queue:listen',
    description: 'Process queued jobs (bank sync, recurring, notifications, PDF, ...)',
)]
final class QueueListenCommand extends Command
{
    private const DEFAULT_LIMIT = 50;
    private const MAX_LIMIT = 1000;
    private const DEFAULT_SLEEP = 5;
    private const MAX_SLEEP = 300;

    public function __construct(
        private readonly JobServiceInterface $jobService,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('limit', null, InputOption::VALUE_REQUIRED, 'Maximum jobs per run (default: 50)')
            ->addOption('type', null, InputOption::VALUE_REQUIRED, 'Process only these types (comma-separated)')
            ->addOption('sleep', null, InputOption::VALUE_REQUIRED, 'Pause between polls in seconds (default: 5, max 300)')
            ->addOption('watch', null, InputOption::VALUE_NONE, 'Keep running and poll the queue');
        $this->addArgument(
            'type',
            InputArgument::OPTIONAL,
            'Job type to process (shorthand for --type)',
        );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $limit = $this->intOption($input, 'limit', self::DEFAULT_LIMIT, 1, self::MAX_LIMIT);

        if ($limit === null) {
            $output->writeln('<error>Invalid --limit value.</error>');
            return Command::FAILURE;
        }

        $sleep = $this->intOption($input, 'sleep', self::DEFAULT_SLEEP, 1, self::MAX_SLEEP);

        if ($sleep === null) {
            $output->writeln('<error>Invalid --sleep value.</error>');
            return Command::FAILURE;
        }

        $rawTypes = $input->getOption('type');
        $rawArgument = $input->getArgument('type');
        $raw = is_string($rawTypes) && $rawTypes !== ''
            ? $rawTypes
            : (is_string($rawArgument) ? $rawArgument : '');

        $types = $this->parseTypes($raw, $output);

        if ($types === null) {
            return Command::FAILURE;
        }

        $watch = (bool) $input->getOption('watch');

        do {
            $result = $this->jobService->process($types, $limit);

            if ($result->processed > 0) {
                $output->writeln(sprintf(
                    'Jobs: processed=%d succeeded=%d failed=%d',
                    $result->processed,
                    $result->succeeded,
                    $result->failed,
                ));

                foreach ($result->errors as $error) {
                    $output->writeln('<comment>' . $error . '</comment>');
                }
            }

            if ($watch) {
                usleep($sleep * 1000 * 1000);
            }
        } while ($watch);

        return Command::SUCCESS;
    }

    /**
     * @return list<JobType>|null null = некорректный тип
     */
    private function parseTypes(string $raw, OutputInterface $output): ?array
    {
        $names = array_filter(
            array_map(static fn (string $name): string => trim($name), explode(',', $raw)),
            static fn (string $name): bool => $name !== '',
        );

        if (count($names) === 0) {
            return [];
        }

        $types = [];

        foreach ($names as $name) {
            if (!in_array($name, JobType::values(), true)) {
                $output->writeln(sprintf('<error>Unknown job type "%s".</error>', $name));
                return null;
            }

            $types[] = JobType::from($name);
        }

        return $types;
    }

    private function intOption(InputInterface $input, string $name, int $default, int $min, int $max): ?int
    {
        $value = $input->getOption($name);

        if ($value === null || $value === '') {
            return $default;
        }

        $parsed = (int) $value;

        return $parsed < $min || $parsed > $max ? null : max($min, min($parsed, $max));
    }
}
