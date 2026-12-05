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

use App\Module\Crm\Domain\Exception\AmoConnectionException;
use App\Module\Crm\Domain\Repository\AmoCatalogElementRepositoryInterface;
use App\Module\Crm\Domain\Repository\AmoEntityMappingRepositoryInterface;
use App\Module\Crm\Domain\Repository\AmoEntityProductRepositoryInterface;
use App\Module\Crm\Domain\Service\AmoConnectionServiceInterface;
use App\Module\Deal\Domain\Service\DealItemServiceInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'crm:amocrm:import-deal-items',
    description: 'Перенести архивные связи сделок amoCRM в строки сделок Finik',
)]
final class AmoDealItemsImportCommand extends Command
{
    public function __construct(
        private readonly AmoConnectionServiceInterface $connection,
        private readonly AmoEntityProductRepositoryInterface $links,
        private readonly AmoEntityMappingRepositoryInterface $mappings,
        private readonly AmoCatalogElementRepositoryInterface $catalogElements,
        private readonly DealItemServiceInterface $dealItems,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('sync-amounts', null, InputOption::VALUE_NONE, 'Пересчитать суммы сделок по строкам');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $state = $this->connection->getState();
        if (!$state->configured || $state->accountId === null) {
            $output->writeln('<error>' . AmoConnectionException::notConfigured()->getMessage() . '</error>');

            return Command::FAILURE;
        }
        $accountId = (string) $state->accountId;
        $syncAmounts = (bool) $input->getOption('sync-amounts');

        $grouped = [];
        foreach ($this->links->findAll($accountId, 'leads') as $link) {
            $mapping = $this->mappings->findByAmo($accountId, 'leads', $link->getAmoEntityId());
            $dealId = $mapping?->getFinikEntityId();
            if ($dealId === null) {
                continue;
            }

            $element = $this->catalogElements->findByAmoElementId($accountId, $link->getAmoProductId());
            $grouped[$dealId][] = [
                'name' => $link->getName() ?? ('amoCRM product ' . $link->getAmoProductId()),
                'quantity' => $link->getQuantity() ?? '1',
                'price' => $link->getPrice() ?? 0,
                'productId' => $element?->getProductId(),
                'unit' => 'шт',
                'source' => \App\Module\Deal\Domain\Enum\DealItemSource::Amocrm,
                'externalId' => $link->getAmoProductId(),
            ];
        }

        $deals = 0;
        $items = 0;
        foreach ($grouped as $dealId => $rows) {
            try {
                $items += $this->dealItems->import($dealId, $rows, $syncAmounts);
                ++$deals;
            } catch (\Throwable $exception) {
                $output->writeln('<error>Сделка ' . $dealId . ': ' . $exception->getMessage() . '</error>');
            }
        }

        $output->writeln('Сделок: ' . $deals . ', строк: ' . $items);

        return Command::SUCCESS;
    }
}
