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

namespace App\Module\Bank\Console;

use App\Module\Bank\Domain\Service\BankCorrespondentSyncServiceInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

use function sprintf;

#[AsCommand(
    name: 'bank:correspondent:sync',
    description: 'Sync bank correspondents into the Counterparty directory',
)]
final class BankCorrespondentSyncCommand extends Command
{
    public function __construct(
        private readonly BankCorrespondentSyncServiceInterface $syncService,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('connection-id', InputArgument::REQUIRED, 'Bank connection id')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Do not persist changes');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $connectionId = (int) $input->getArgument('connection-id');
        $dryRun = (bool) $input->getOption('dry-run');

        $result = $this->syncService->syncCorrespondents($connectionId, $dryRun);

        $output->writeln(sprintf(
            '[%s] dry-run=%s created=%d updated=%d failed=%d',
            $result->getStatus(),
            $dryRun ? 'yes' : 'no',
            $result->getCreated(),
            $result->getUpdated(),
            $result->getFailed(),
        ));

        foreach ($result->getErrors() as $error) {
            $output->writeln('<error>' . $error . '</error>');
        }

        return Command::SUCCESS;
    }
}