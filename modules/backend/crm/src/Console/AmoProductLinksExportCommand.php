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
use App\Module\Crm\Domain\Repository\AmoEntityProductRepositoryInterface;
use App\Module\Crm\Domain\Service\AmoConnectionServiceInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

use function fclose;
use function fopen;
use function fputcsv;
use function fwrite;

#[AsCommand(
    name: 'crm:amocrm:export-product-links',
    description: 'Выгрузить архив связей сделок amoCRM с товарами в CSV',
)]
final class AmoProductLinksExportCommand extends Command
{
    public function __construct(
        private readonly AmoConnectionServiceInterface $connection,
        private readonly AmoEntityProductRepositoryInterface $links,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('output', 'o', InputOption::VALUE_REQUIRED, 'Путь к CSV-файлу', 'product-links.csv');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $state = $this->connection->getState();
        if (!$state->configured || $state->accountId === null) {
            $output->writeln('<error>' . AmoConnectionException::notConfigured()->getMessage() . '</error>');

            return Command::FAILURE;
        }

        $path = (string) $input->getOption('output');
        $handle = fopen($path, 'wb');
        if ($handle === false) {
            $output->writeln('<error>Не удалось открыть ' . $path . ' для записи.</error>');

            return Command::FAILURE;
        }

        fwrite($handle, "\xEF\xBB\xBF");
        fputcsv($handle, ['entity_type', 'entity_id', 'product_id', 'name', 'quantity', 'price_kopecks', 'currency'], ';');

        $count = 0;
        foreach ($this->links->findAll((string) $state->accountId) as $link) {
            fputcsv($handle, [
                $link->getAmoEntityType(),
                $link->getAmoEntityId(),
                $link->getAmoProductId(),
                $link->getName() ?? '',
                $link->getQuantity() ?? '',
                $link->getPrice() === null ? '' : (string) $link->getPrice(),
                $link->getCurrency() ?? '',
            ], ';');
            ++$count;
        }
        fclose($handle);

        $output->writeln('Экспортировано связей: ' . $count . ' → ' . $path);

        return Command::SUCCESS;
    }
}
