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

namespace App\Module\Import\Console;

use App\Module\Import\Domain\Service\ImportServiceInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

use function sprintf;

/**
 * Housekeeping импорта: удаляет незавершённые сессии (previewed) вместе с
 * файлами стейджа. `--days=0` — убрать всё (используется в тестовой уборке).
 */
#[AsCommand(
    name: 'import:purge',
    description: 'Delete stale import sessions with their staged files',
)]
final class ImportPurgeCommand extends Command
{
    public function __construct(
        private readonly ImportServiceInterface $importService,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('days', null, InputOption::VALUE_REQUIRED, 'Delete sessions older than N days (0 = all)', '7');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $days = (int) $input->getOption('days');

        if ($days < 0) {
            $output->writeln('<error>--days must be 0 or greater.</error>');

            return Command::FAILURE;
        }

        $deleted = $this->importService->purgeOlderThan($days);

        $output->writeln(sprintf('Import sessions purged: %d', $deleted));

        return Command::SUCCESS;
    }

}