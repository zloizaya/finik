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

use App\Environment;
use App\Module\CrmAutomation\Application\Seed\CrmAutomationDemoSeeder;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

use function sprintf;

/**
 * Идемпотентный сид демо-правил автоматизации CRM.
 *
 * Рассчитан на dev/test-базу с демо-данными (`db:seed`): правила ссылаются на
 * стадии воронки и демо-сделки. В prod не запускается.
 */
#[AsCommand(
    name: 'crm-automation:seed',
    description: 'Seed idempotent demo CRM automation rules for seeded deals',
)]
final class CrmAutomationSeedCommand extends Command
{
    public function __construct(
        private readonly CrmAutomationDemoSeeder $seeder,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if (Environment::isProd()) {
            $output->writeln('<error>crm-automation:seed is dev/test only.</error>');

            return Command::FAILURE;
        }

        try {
            $result = $this->seeder->seed();
        } catch (Throwable $exception) {
            $output->writeln('<error>' . $exception->getMessage() . '</error>');

            return Command::FAILURE;
        }

        $output->writeln(sprintf(
            'CRM automation demo rules: created=%d skipped=%d',
            $result['created'],
            $result['skipped'],
        ));

        foreach ($result['warnings'] as $warning) {
            $output->writeln('<comment>' . $warning . '</comment>');
        }

        return Command::SUCCESS;
    }
}
