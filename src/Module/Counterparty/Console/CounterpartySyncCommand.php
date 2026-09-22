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

namespace App\Module\Counterparty\Console;

use App\Module\Counterparty\Domain\Service\CounterpartySyncServiceInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Импорт контрагентов из внешнего источника (SberAPI).
 */
#[AsCommand(
    name: 'counterparty:sync',
    description: 'Sync counterparties from external source',
)]
final class CounterpartySyncCommand extends Command
{
    public function __construct(
        private readonly CounterpartySyncServiceInterface $syncService,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $result = $this->syncService->syncCounterparties();

        $output->writeln(sprintf(
            'Counterparties sync: %s (created %d, updated %d, failed %d).',
            $result->getStatus(),
            $result->getCreated(),
            $result->getUpdated(),
            $result->getFailed(),
        ));

        foreach ($result->getErrors() as $error) {
            $output->writeln('  - ' . $error);
        }

        return $result->getFailed() === 0 ? Command::SUCCESS : Command::FAILURE;
    }
}