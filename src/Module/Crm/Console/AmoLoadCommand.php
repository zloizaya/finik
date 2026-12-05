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

namespace App\Module\Crm\Console;

use App\Module\Crm\Application\Service\AmoLoadService;
use App\Module\Crm\Domain\Enum\AmoImportEntityType;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

#[AsCommand(
    name: 'crm:amocrm:load',
    description: 'Load extracted amoCRM JSON into Finik entities',
)]
final class AmoLoadCommand extends Command
{
    public function __construct(private readonly AmoLoadService $loader)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('entity', null, InputOption::VALUE_REQUIRED, 'Тип сущности (companies, contacts, ...)')
            ->addOption('limit', null, InputOption::VALUE_REQUIRED, 'Максимум записей для пилота', '0')
            ->addOption('exclude-status', null, InputOption::VALUE_REQUIRED, 'Не импортировать сделки в указанных статусах (id через запятую)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $raw = $input->getOption('entity');
        $types = [];

        if (is_string($raw) && trim($raw) !== '') {
            foreach (explode(',', $raw) as $code) {
                $code = trim($code);
                if ($code === '') {
                    continue;
                }
                $type = AmoImportEntityType::tryFrom($code);
                if ($type === null) {
                    $output->writeln('<error>Unknown entity type: ' . $code . '</error>');

                    return Command::FAILURE;
                }
                $types[] = $type;
            }
        } else {
            $types = [
                AmoImportEntityType::PIPELINES,
                AmoImportEntityType::CUSTOM_FIELDS,
                AmoImportEntityType::COMPANIES,
                AmoImportEntityType::CONTACTS,
                AmoImportEntityType::LEADS,
                AmoImportEntityType::TASKS,
                AmoImportEntityType::NOTES,
                AmoImportEntityType::CALLS,
                AmoImportEntityType::EVENTS,
                AmoImportEntityType::UNSORTED,
                AmoImportEntityType::CUSTOMERS,
                AmoImportEntityType::CATALOGS,
                AmoImportEntityType::CATALOG_ELEMENTS,
            ];
        }

        $limit = max(0, (int) $input->getOption('limit'));
        $excludeStatusIds = [];
        $rawExclude = $input->getOption('exclude-status');
        if (is_string($rawExclude) && trim($rawExclude) !== '') {
            foreach (explode(',', $rawExclude) as $statusId) {
                $statusId = trim($statusId);
                if ($statusId !== '' && ctype_digit($statusId)) {
                    $excludeStatusIds[] = (int) $statusId;
                }
            }
        }

        try {
            foreach ($types as $type) {
                $run = $this->loader->load($type, $limit, $excludeStatusIds);
                $output->writeln(sprintf(
                    '<info>%s</info>: loaded=%d skipped=%d failed=%d',
                    $type->label(),
                    $run->getLoadedCount(),
                    $run->getSkippedCount(),
                    $run->getFailedCount(),
                ));
            }
        } catch (Throwable $exception) {
            $output->writeln('<error>' . $exception->getMessage() . '</error>');

            return Command::FAILURE;
        }

        return Command::SUCCESS;
    }
}
