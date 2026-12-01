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

use App\Module\CrmAutomation\Domain\Service\ActionTypeSyncServiceInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

use function sprintf;

/**
 * Синхронизация справочника действий автоматизации с кодовым реестром.
 * Идемпотентна: повторный запуск не создаёт дублей.
 */
#[AsCommand(
    name: 'crm-automation:sync',
    description: 'Sync CRM automation action types from the code registry (idempotent)',
)]
final class CrmAutomationSyncCommand extends Command
{
    public function __construct(
        private readonly ActionTypeSyncServiceInterface $syncService,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $result = $this->syncService->sync();

        $output->writeln(sprintf(
            'CRM automation action types: created=%d updated=%d unchanged=%d total=%d',
            $result->created,
            $result->updated,
            $result->unchanged,
            $result->total(),
        ));

        return Command::SUCCESS;
    }
}
