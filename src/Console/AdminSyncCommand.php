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

namespace App\Console;

use App\Module\Module\Application\Service\ModuleService;
use App\Module\Rbac\Domain\Service\RbacServiceInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'admin:sync',
    description: 'Sync permissions from routes and default roles',
)]
final class AdminSyncCommand extends Command
{
    public function __construct(
        private readonly RbacServiceInterface $rbacService,
        private readonly ModuleService $moduleService,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $changed = $this->rbacService->sync();
        $modulesCreated = $this->moduleService->sync();

        $output->writeln(\sprintf('RBAC sync: %d items created/updated', $changed));
        $output->writeln(\sprintf('Module sync: %d rows created', $modulesCreated));

        return Command::SUCCESS;
    }
}