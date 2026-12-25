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

namespace App\Module\MoyskladImport\Console;

use App\Module\Contract\Domain\Service\ContractServiceInterface;
use App\Module\Counterparty\Domain\Exception\CounterpartyConflictException;
use App\Module\Counterparty\Domain\Service\CounterpartyServiceInterface;
use App\Module\Inventory\Domain\Service\ProductServiceInterface;
use App\Module\Invoice\Domain\Service\InvoiceServiceInterface;
use App\Module\LegalEntity\Domain\Service\LegalEntityServiceInterface;
use App\Module\MoyskladImport\Domain\Repository\MoyskladImportMapRepositoryInterface;
use App\Module\Payroll\Domain\Service\EmployeeServiceInterface;
use App\Module\Project\Domain\Service\ProjectServiceInterface;
use App\Module\Transaction\Domain\Service\TransactionServiceInterface;
use InvalidArgumentException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

use function in_array;
use function sprintf;

#[AsCommand(
    name: 'moysklad:clear',
    description: 'Delete all records imported from MoiSklad and the import map',
)]
final class MoyskladClearCommand extends Command
{
    private const ENTITY_TYPE_PAYMENT_IN = 'paymentIn';
    private const ENTITY_TYPE_PAYMENT_OUT = 'paymentOut';
    private const ENTITY_TYPE_DEMAND = 'demand';
    private const ENTITY_TYPE_INVOICE_OUT = 'invoiceOut';
    private const ENTITY_TYPE_INVOICE_IN = 'invoiceIn';
    private const ENTITY_TYPE_CONTRACT = 'contract';
    private const ENTITY_TYPE_PROJECT = 'project';
    private const ENTITY_TYPE_EMPLOYEE = 'employee';
    private const ENTITY_TYPE_PRODUCT = 'product';
    private const ENTITY_TYPE_COUNTERPARTY = 'counterparty';
    private const ENTITY_TYPE_LEGAL_ENTITY = 'organization';

    private const DELETE_ORDER = [
        self::ENTITY_TYPE_PAYMENT_IN,
        self::ENTITY_TYPE_PAYMENT_OUT,
        self::ENTITY_TYPE_DEMAND,
        self::ENTITY_TYPE_INVOICE_OUT,
        self::ENTITY_TYPE_INVOICE_IN,
        self::ENTITY_TYPE_CONTRACT,
        self::ENTITY_TYPE_PROJECT,
        self::ENTITY_TYPE_EMPLOYEE,
        self::ENTITY_TYPE_PRODUCT,
        self::ENTITY_TYPE_COUNTERPARTY,
        self::ENTITY_TYPE_LEGAL_ENTITY,
    ];

    public function __construct(
        private readonly MoyskladImportMapRepositoryInterface $mapRepository,
        private readonly TransactionServiceInterface $transactionService,
        private readonly InvoiceServiceInterface $invoiceService,
        private readonly ContractServiceInterface $contractService,
        private readonly ProjectServiceInterface $projectService,
        private readonly EmployeeServiceInterface $employeeService,
        private readonly ProductServiceInterface $productService,
        private readonly CounterpartyServiceInterface $counterpartyService,
        private readonly LegalEntityServiceInterface $legalEntityService,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $deleted = 0;
        $errors = 0;

        foreach (self::DELETE_ORDER as $entityType) {
            foreach ($this->mapRepository->findAll() as $map) {
                if ($map->getEntityType() !== $entityType) {
                    continue;
                }

                $finikId = $map->getFinikId();
                if ($finikId === null) {
                    $this->mapRepository->delete($map);
                    continue;
                }

                try {
                    $this->deleteEntity($entityType, $finikId);
                    $this->mapRepository->delete($map);
                    $deleted++;
                } catch (CounterpartyConflictException) {
                    $this->mapRepository->delete($map);
                    $deleted++;
                } catch (Throwable $e) {
                    $errors++;
                    $output->writeln(sprintf(
                        '<error>Не удалось удалить %s #%d: %s</error>',
                        $entityType,
                        $finikId,
                        $e->getMessage(),
                    ));
                }
            }
        }

        foreach ($this->mapRepository->findAll() as $map) {
            if (!in_array($map->getEntityType(), self::DELETE_ORDER, true)) {
                $this->mapRepository->delete($map);
            }
        }

        $output->writeln(sprintf('Deleted: %d, Errors: %d', $deleted, $errors));

        return $errors === 0 ? Command::SUCCESS : Command::FAILURE;
    }

    private function deleteEntity(string $entityType, int $finikId): void
    {
        match ($entityType) {
            self::ENTITY_TYPE_PAYMENT_IN,
            self::ENTITY_TYPE_PAYMENT_OUT,
            self::ENTITY_TYPE_DEMAND => $this->transactionService->delete($finikId),
            self::ENTITY_TYPE_INVOICE_OUT,
            self::ENTITY_TYPE_INVOICE_IN => $this->invoiceService->delete($finikId),
            self::ENTITY_TYPE_CONTRACT => $this->contractService->delete($finikId),
            self::ENTITY_TYPE_PROJECT => $this->projectService->delete($finikId),
            self::ENTITY_TYPE_EMPLOYEE => $this->employeeService->delete($finikId),
            self::ENTITY_TYPE_PRODUCT => $this->productService->delete($finikId),
            self::ENTITY_TYPE_COUNTERPARTY => $this->counterpartyService->delete($finikId),
            self::ENTITY_TYPE_LEGAL_ENTITY => $this->legalEntityService->delete($finikId),
            default => throw new InvalidArgumentException(sprintf(
                'Неизвестный тип импортированной записи: %s.',
                $entityType,
            )),
        };
    }
}
