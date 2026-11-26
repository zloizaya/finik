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

namespace App\Module\Settings\Console;

use App\Module\Settings\Domain\Exception\DatabasePurgeException;
use App\Module\Settings\Domain\Service\DatabasePurgeServiceInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

use function sprintf;

/**
 * Техническая команда полной очистки базы (для тестового окружения и ops).
 */
#[AsCommand(
    name: 'db:purge',
    description: 'Delete all data except the first administrator',
)]
final class DatabasePurgeCommand extends Command
{
    public function __construct(
        private readonly DatabasePurgeServiceInterface $purgeService,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('force', null, InputOption::VALUE_NONE, 'Confirm destructive operation');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if (!$input->getOption('force')) {
            $output->writeln('<error>Refusing to purge without --force.</error>');

            return Command::FAILURE;
        }

        try {
            $result = $this->purgeService->purge(DatabasePurgeServiceInterface::CONFIRMATION_PHRASE);
        } catch (DatabasePurgeException $e) {
            $output->writeln('<error>' . $e->getMessage() . '</error>');

            return Command::FAILURE;
        }

        $output->writeln(sprintf(
            'Database purged: admin=%s (%d), deletedRows=%d, deletedUsers=%d, clearedTables=%d',
            $result->getAdminEmail(),
            $result->getAdminId(),
            $result->getDeletedRows(),
            $result->getDeletedUsers(),
            $result->getClearedTables(),
        ));

        return Command::SUCCESS;
    }
}
