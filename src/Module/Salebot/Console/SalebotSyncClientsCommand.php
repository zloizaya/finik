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

namespace App\Module\Salebot\Console;

use App\Module\Salebot\Domain\Service\SalebotClientServiceInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

#[AsCommand(
    name: 'salebot:sync-clients',
    description: 'Синхронизировать клиентов Salebot в Finik',
)]
final class SalebotSyncClientsCommand extends Command
{
    public function __construct(private readonly SalebotClientServiceInterface $clients)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('after-id', null, InputOption::VALUE_REQUIRED, 'Начать после id клиента Salebot')
            ->addOption('limit', null, InputOption::VALUE_REQUIRED, 'Клиентов на страницу (1..500)', '500')
            ->addOption('max-pages', null, InputOption::VALUE_REQUIRED, 'Максимум страниц', '20');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $afterId = $input->getOption('after-id');
        $afterId = is_string($afterId) && trim($afterId) !== '' ? trim($afterId) : null;
        $limit = max(1, min(500, (int) $input->getOption('limit')));
        $maxPages = max(1, min(100, (int) $input->getOption('max-pages')));

        try {
            $pages = $this->clients->syncClients($afterId, $limit, $maxPages);
        } catch (Throwable $exception) {
            $output->writeln('<error>' . $exception->getMessage() . '</error>');

            return Command::FAILURE;
        }

        $output->writeln(sprintf('<info>Синхронизировано страниц: %d</info>', $pages));

        return Command::SUCCESS;
    }
}
