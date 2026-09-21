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

namespace App\Module\SberCorrespondent\Console;

use App\Module\SberCorrespondent\Domain\Service\SberCorrespondentSyncServiceInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'sber:correspondents:sync',
    description: 'Sync Sber correspondents directory (upsert by external_id)',
)]
final class SberCorrespondentSyncCommand extends Command
{
    public function __construct(
        private readonly SberCorrespondentSyncServiceInterface $syncService,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption(
            'dry-run',
            null,
            InputOption::VALUE_NONE,
            'Show what would be created/updated without writing to DB',
        );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $dryRun = (bool) $input->getOption('dry-run');

        $result = $this->syncService->syncCorrespondents($dryRun);

        $output->writeln(sprintf(
            '%s: %s created=%d updated=%d failed=%d',
            $dryRun ? 'dry-run' : 'sync',
            $result->getStatus(),
            $result->getCreated(),
            $result->getUpdated(),
            $result->getFailed(),
        ));

        foreach ($result->getErrors() as $error) {
            $output->writeln('<comment>' . $error . '</comment>');
        }

        return Command::SUCCESS;
    }
}