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

namespace App\Module\Inventory\Console;

use App\Module\Inventory\Domain\Repository\ProductFolderRepositoryInterface;
use App\Module\Inventory\Domain\Repository\ProductRepositoryInterface;
use App\Module\Inventory\Domain\Repository\StockMovementRepositoryInterface;
use App\Module\Inventory\Domain\Repository\StockReceiptRepositoryInterface;
use App\Module\Inventory\Domain\Repository\StockRepositoryInterface;
use App\Module\Inventory\Domain\Repository\WarehouseRepositoryInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Техническая команда: жёстко удаляет движения, товары и склады.
 * Остатки и оценка считаются по всей таблице движений, а товар/склад с
 * движениями удалить через API нельзя (409) — подчистка общей тестовой БД
 * делается здесь (как `asset:clear` и `payroll:clear`).
 */
#[AsCommand(
    name: 'inventory:clear',
    description: 'Delete all stock movements, products and warehouses (test helper)',
)]
final class InventoryClearCommand extends Command
{
    public function __construct(
        private readonly StockRepositoryInterface $stockRepository,
        private readonly StockReceiptRepositoryInterface $stockReceiptRepository,
        private readonly StockMovementRepositoryInterface $movementRepository,
        private readonly ProductRepositoryInterface $productRepository,
        private readonly ProductFolderRepositoryInterface $folderRepository,
        private readonly WarehouseRepositoryInterface $warehouseRepository,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $this->stockReceiptRepository->deleteAll();
        $this->stockRepository->deleteAll();
        $this->movementRepository->deleteAll();
        $this->productRepository->deleteAll();
        $this->folderRepository->deleteAll();
        $this->warehouseRepository->deleteAll();
        $output->writeln('Stock receipts, movements, products and warehouses cleared.');

        return Command::SUCCESS;
    }
}
