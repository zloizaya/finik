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

namespace App\Module\Module\Console;

use App\Module\Module\Application\Service\ModuleService;
use App\Shared\Module\ModuleRegistryInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

use function sprintf;

#[AsCommand(name: 'module:list', description: 'List registered modules and their state')]
final class ModuleListCommand extends Command
{
    public function __construct(
        private readonly ModuleRegistryInterface $registry,
        private readonly ModuleService $moduleService,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $enabled = $this->moduleService->getEnabled();

        foreach ($this->registry->all() as $key => $definition) {
            $output->writeln(sprintf(
                '%-24s %-8s %-6s %s',
                $key,
                ($enabled[$key] ?? true) ? 'enabled' : 'disabled',
                $definition->core ? 'core' : 'module',
                $definition->title,
            ));
        }

        return Command::SUCCESS;
    }
}
