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

namespace App\Module\MoyskladImport\Application\Service;

use App\Module\Currency\Domain\Service\CurrencyServiceInterface;
use App\Module\Invoice\Domain\Repository\InvoiceRepositoryInterface;
use App\Module\Invoice\Domain\Service\InvoiceServiceInterface;
use App\Module\MoyskladImport\Application\Dto\MoyskladInvoiceDto;
use App\Module\MoyskladImport\Application\Dto\MoyskladPaymentDto;
use App\Module\MoyskladImport\Application\Mapper\MoyskladDocumentMapper;
use App\Module\Transaction\Domain\Repository\TransactionRepositoryInterface;
use App\Module\Transaction\Domain\Service\TransactionServiceInterface;
use App\Module\Wallet\Domain\Repository\WalletRepositoryInterface;
use App\Shared\Domain\Money\Rounding;
use function implode;
use function is_string;
use function mb_strtolower;
use function mb_substr;

use App\Module\Auth\Domain\Repository\UserRepositoryInterface;
use App\Module\Contract\Domain\Repository\ContractRepositoryInterface;
use App\Module\Contract\Domain\Service\ContractServiceInterface;
use App\Module\Inventory\Domain\Repository\ProductRepositoryInterface;
use App\Module\Inventory\Domain\Service\ProductServiceInterface;
use App\Module\LegalEntity\Domain\Repository\LegalEntityRepositoryInterface;
use App\Module\LegalEntity\Domain\Service\LegalEntityServiceInterface;
use App\Module\MoyskladImport\Application\Dto\MoyskladContractDto;
use App\Module\MoyskladImport\Application\Dto\MoyskladEmployeeDto;
use App\Module\MoyskladImport\Application\Dto\MoyskladLegalEntityDto;
use App\Module\MoyskladImport\Application\Dto\MoyskladProductDto;
use App\Module\MoyskladImport\Application\Dto\MoyskladProjectDto;
use App\Module\MoyskladImport\Application\Mapper\MoyskladCatalogMapper;
use App\Module\MoyskladImport\Domain\Exception\MoyskladConfigurationException;
use App\Module\Payroll\Domain\Repository\EmployeeRepositoryInterface;
use App\Module\Payroll\Domain\Service\EmployeeServiceInterface;
use App\Module\Project\Domain\Repository\ProjectRepositoryInterface;
use App\Module\Project\Domain\Service\ProjectServiceInterface;

use App\Module\Counterparty\Domain\Entity\Counterparty;
use App\Module\Counterparty\Domain\Exception\CounterpartyConflictException;
use App\Module\Counterparty\Domain\Exception\CounterpartyNotFoundException;
use App\Module\Counterparty\Domain\Exception\CounterpartyValidationException;
use App\Module\Counterparty\Domain\Exception\DuplicateCounterpartyException;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\Counterparty\Domain\Service\CounterpartyServiceInterface;
use App\Module\MoyskladImport\Application\Dto\MoyskladCounterpartyDto;
use App\Module\MoyskladImport\Application\Dto\MoyskladImportOptions;
use App\Module\MoyskladImport\Application\Dto\MoyskladImportSummary;
use App\Module\MoyskladImport\Application\Mapper\MoyskladCounterpartyMapper;
use App\Module\MoyskladImport\Domain\Entity\MoyskladImportMap;
use App\Module\MoyskladImport\Domain\Exception\MoyskladMappingException;
use App\Module\MoyskladImport\Domain\Repository\MoyskladImportMapRepositoryInterface;
use App\Module\MoyskladImport\Domain\Service\MoyskladClientInterface;
use DateTimeImmutable;
use InvalidArgumentException;
use Throwable;

use function in_array;
use function is_scalar;
use function sprintf;
use function strtolower;
use function trim;

final class MoyskladImportService implements MoyskladImportServiceInterface
{
    public const ENTITY_TYPE_COUNTERPARTY = 'counterparty';
    public const ENTITY_TYPE_LEGAL_ENTITY = 'organization';
    public const ENTITY_TYPE_STORE = 'store';
    public const ENTITY_TYPE_PRODUCT = 'product';
    public const ENTITY_TYPE_EMPLOYEE = 'employee';
    public const ENTITY_TYPE_CONTRACT = 'contract';
    public const ENTITY_TYPE_PROJECT = 'project';
    public const ENTITY_TYPE_INVOICE_OUT = 'invoiceOut';
    public const ENTITY_TYPE_INVOICE_IN = 'invoiceIn';
    public const ENTITY_TYPE_PAYMENT_IN = 'paymentIn';
    public const ENTITY_TYPE_PAYMENT_OUT = 'paymentOut';
    public const ENTITY_TYPE_DEMAND = 'demand';
    public const ALL_ENTITIES = [
        'counterparties',
        'organizations',
        'stores',
        'products',
        'employees',
        'contracts',
        'projects',
        'invoices',
        'payments',
        'demands',
    ];
    public const SUPPORTED_ENTITIES = [
        'all',
        'counterparties',
        'organizations',
        'stores',
        'products',
        'employees',
        'contracts',
        'projects',
        'invoices',
        'invoices-out',
        'invoices-in',
        'invoiceout',
        'invoicein',
        'payments',
        'payments-in',
        'payments-out',
        'paymentin',
        'paymentout',
        'demands',
        'demand',
    ];

    public function __construct(
        private readonly MoyskladClientInterface $client,
        private readonly MoyskladCounterpartyMapper $counterpartyMapper,
        private readonly MoyskladImportMapRepositoryInterface $mapRepository,
        private readonly CounterpartyServiceInterface $counterpartyService,
        private readonly CounterpartyRepositoryInterface $counterpartyRepository,
        private readonly MoyskladFileLogger $logger,
        private readonly ?MoyskladCatalogMapper $catalogMapper = null,
        private readonly ?LegalEntityServiceInterface $legalEntityService = null,
        private readonly ?LegalEntityRepositoryInterface $legalEntityRepository = null,
        private readonly ?ProductServiceInterface $productService = null,
        private readonly ?ProductRepositoryInterface $productRepository = null,
        private readonly ?EmployeeServiceInterface $employeeService = null,
        private readonly ?EmployeeRepositoryInterface $employeeRepository = null,
        private readonly ?ContractServiceInterface $contractService = null,
        private readonly ?ContractRepositoryInterface $contractRepository = null,
        private readonly ?ProjectServiceInterface $projectService = null,
        private readonly ?ProjectRepositoryInterface $projectRepository = null,
        private readonly ?UserRepositoryInterface $userRepository = null,
        private readonly ?MoyskladDocumentMapper $documentMapper = null,
        private readonly ?InvoiceServiceInterface $invoiceService = null,
        private readonly ?InvoiceRepositoryInterface $invoiceRepository = null,
        private readonly ?TransactionServiceInterface $transactionService = null,
        private readonly ?TransactionRepositoryInterface $transactionRepository = null,
        private readonly ?WalletRepositoryInterface $walletRepository = null,
        private readonly ?CurrencyServiceInterface $currencyService = null,
    ) {
    }

    public function import(MoyskladImportOptions $options): MoyskladImportSummary
    {
        $summary = new MoyskladImportSummary();
        $entity = strtolower(trim($options->entity));

        if (!in_array($entity, self::SUPPORTED_ENTITIES, true)) {
            throw new InvalidArgumentException(sprintf('Сущность импорта «%s» пока не поддерживается.', $options->entity));
        }

        if ($entity === 'all') {
            foreach (self::ALL_ENTITIES as $entityName) {
                $this->importEntity($entityName, $options, $summary);
            }
        } else {
            $this->importEntity($entity, $options, $summary);
        }

        return $summary;
    }

    private function importEntity(string $entity, MoyskladImportOptions $options, MoyskladImportSummary $summary): void
    {
        switch ($entity) {
            case 'counterparties':
                $this->importCounterparties($options, $summary);
                return;
            case 'organizations':
                $this->importOrganizations($options, $summary);
                return;
            case 'stores':
                $this->importStores($options, $summary);
                return;
            case 'products':
                $this->importProducts($options, $summary);
                return;
            case 'employees':
                $this->importEmployees($options, $summary);
                return;
            case 'contracts':
                $this->importContracts($options, $summary);
                return;
            case 'projects':
                $this->importProjects($options, $summary);
                return;
            case 'invoices':
                $this->importInvoicesOut($options, $summary);
                $this->importInvoicesIn($options, $summary);
                return;
            case 'invoices-out':
            case 'invoiceout':
                $this->importInvoicesOut($options, $summary);
                return;
            case 'invoices-in':
            case 'invoicein':
                $this->importInvoicesIn($options, $summary);
                return;
            case 'payments':
                $this->importPaymentsIn($options, $summary);
                $this->importPaymentsOut($options, $summary);
                return;
            case 'payments-in':
            case 'paymentin':
                $this->importPaymentsIn($options, $summary);
                return;
            case 'payments-out':
            case 'paymentout':
                $this->importPaymentsOut($options, $summary);
                return;
            case 'demands':
            case 'demand':
                $this->importDemands($options, $summary);
                return;
            default:
                throw new InvalidArgumentException(sprintf('Сущность импорта «%s» пока не поддерживается.', $entity));
        }
    }

    private function importCounterparties(MoyskladImportOptions $options, MoyskladImportSummary $summary): void
    {
        $query = [];
        $processed = 0;

        foreach ($this->client->fetchAll('counterparty', $query) as $raw) {
            if ($options->limit !== null && $processed >= $options->limit) {
                break;
            }

            $processed++;
            $rawId = $raw['id'] ?? null;
            $rawIdString = is_scalar($rawId) ? (string) $rawId : null;
            $this->logger->info('Получена запись counterparty из МойСклад', ['id' => $rawIdString]);

            try {
                $dto = $this->counterpartyMapper->map($raw);
                $this->importCounterparty($dto, $options, $summary);
            } catch (MoyskladMappingException $e) {
                $summary->addError();
                $this->logger->error('Ошибка маппинга контрагента МойСклад', [
                    'id' => $rawIdString,
                    'error' => $e->getMessage(),
                ]);
            } catch (Throwable $e) {
                $summary->addError();
                $this->logger->error('Ошибка импорта контрагента МойСклад', [
                    'id' => $rawIdString,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }

    private function importCounterparty(
        MoyskladCounterpartyDto $dto,
        MoyskladImportOptions $options,
        MoyskladImportSummary $summary,
    ): void {
        $map = $this->mapRepository->findByMoyskladId(self::ENTITY_TYPE_COUNTERPARTY, $dto->externalId);

        if ($map !== null && !$options->force && hash_equals($map->getHash(), $dto->hash)) {
            $summary->addSkipped();
            $this->logger->info('Контрагент МойСклад не изменился — пропуск', [
                'moyskladId' => $dto->externalId,
                'finikId' => $map->getFinikId(),
            ]);

            return;
        }

        $existing = $this->findExistingCounterparty($dto, $map);

        if ($existing !== null) {
            $this->updateExisting($existing, $dto, $map, $options, $summary);

            return;
        }

        if ($options->dryRun) {
            $summary->addImported();
            $this->logger->info('Dry-run: контрагент МойСклад будет создан', [
                'moyskladId' => $dto->externalId,
                'name' => $dto->name,
            ]);

            return;
        }

        try {
            $created = $this->counterpartyService->create(
                name: $dto->name,
                inn: $dto->inn,
                kpp: $dto->kpp,
                ogrn: $dto->ogrn,
                isCustomer: $dto->isCustomer,
                isSupplier: $dto->isSupplier,
                email: $dto->email,
                phone: $dto->phone,
                okved: $dto->okved,
                legalAddress: $dto->legalAddress,
                actualAddress: $dto->actualAddress,
                directorName: $dto->directorName,
                externalId: $dto->externalId,
                status: $dto->status,
            );
        } catch (DuplicateCounterpartyException $e) {
            $duplicate = $dto->email !== null
                ? $this->counterpartyRepository->findByEmail($dto->email)
                : null;

            if ($duplicate === null) {
                throw $e;
            }

            $this->updateExisting($duplicate, $dto, $map, $options, $summary);

            return;
        }

        $finikId = (int) $created->getId();
        $summary->addImported();
        $this->logger->info('Контрагент МойСклад создан в Finik', [
            'moyskladId' => $dto->externalId,
            'finikId' => $finikId,
        ]);
        $this->saveMap($map, self::ENTITY_TYPE_COUNTERPARTY, $dto->externalId, $dto->hash, $finikId);
    }

    private function updateExisting(
        Counterparty $existing,
        MoyskladCounterpartyDto $dto,
        ?MoyskladImportMap $map,
        MoyskladImportOptions $options,
        MoyskladImportSummary $summary,
    ): void {
        $finikId = (int) $existing->getId();

        if ($options->dryRun) {
            $summary->addUpdated();
            $this->logger->info('Dry-run: контрагент МойСклад будет обновлён', [
                'moyskladId' => $dto->externalId,
                'finikId' => $finikId,
            ]);

            return;
        }

        try {
            $updated = $this->counterpartyService->update($finikId, $dto->toUpdateFields());
            if ($updated->getId() !== null) {
                $finikId = (int) $updated->getId();
            }
        } catch (DuplicateCounterpartyException $e) {
            $duplicate = $dto->email !== null
                ? $this->counterpartyRepository->findByEmail($dto->email)
                : null;

            if ($duplicate === null || (int) $duplicate->getId() === $finikId) {
                throw $e;
            }

            $finikId = (int) $duplicate->getId();
            $this->counterpartyService->update($finikId, $dto->toUpdateFields());
        }

        $summary->addUpdated();
        $this->logger->info('Контрагент МойСклад обновлён в Finik', [
            'moyskladId' => $dto->externalId,
            'finikId' => $finikId,
        ]);
        $this->saveMap($map, self::ENTITY_TYPE_COUNTERPARTY, $dto->externalId, $dto->hash, $finikId);
    }

    private function findExistingCounterparty(
        MoyskladCounterpartyDto $dto,
        ?MoyskladImportMap $map,
    ): ?Counterparty {
        $mapFinikId = $map?->getFinikId();
        if ($mapFinikId !== null) {
            $byMap = $this->counterpartyRepository->findById($mapFinikId);
            if ($byMap !== null) {
                return $byMap;
            }
        }

        $byExternalId = $this->counterpartyRepository->findByExternalId($dto->externalId);
        if ($byExternalId !== null) {
            return $byExternalId;
        }

        if ($dto->inn !== null) {
            $byInn = $this->counterpartyRepository->findByInn($dto->inn);
            if ($byInn !== null) {
                return $byInn;
            }
        }

        if ($dto->email !== null) {
            $byEmail = $this->counterpartyRepository->findByEmail($dto->email);
            if ($byEmail !== null) {
                return $byEmail;
            }
        }

        return $this->counterpartyRepository->findByName($dto->name);
    }

    private function saveMap(
        ?MoyskladImportMap $map,
        string $entityType,
        string $externalId,
        string $hash,
        int $finikId,
    ): void {
        $now = new DateTimeImmutable();
        if ($map === null) {
            $map = new MoyskladImportMap($entityType, $externalId, $hash, $finikId, $now);
        } else {
            $map->markSynced($finikId, $hash, $now);
        }

        $this->mapRepository->save($map);
    }

    private function importOrganizations(MoyskladImportOptions $options, MoyskladImportSummary $summary): void
    {
        $this->importRows('organization', 'организации', $options, $summary, function (array $raw) use ($options, $summary): void {
            $mapper = $this->catalogMapper ?? throw new MoyskladConfigurationException('Маппер справочников МойСклад не настроен.');
            $this->importOrganization($mapper->mapOrganization($raw), $options, $summary);
        });
    }

    private function importStores(MoyskladImportOptions $options, MoyskladImportSummary $summary): void
    {
        $this->importRows('store', 'склада', $options, $summary, function (array $raw) use ($summary): void {
            $name = is_string($raw['name'] ?? null) ? $raw['name'] : 'Без названия';
            $id = is_scalar($raw['id'] ?? null) ? (string) $raw['id'] : '';
            $this->logger->info('Склад МойСклад (справочно, не импортируется)', ['id' => $id, 'name' => $name]);
            $summary->addSkipped();
        });
    }

    private function importProducts(MoyskladImportOptions $options, MoyskladImportSummary $summary): void
    {
        $this->importRows('product', 'товара', $options, $summary, function (array $raw) use ($options, $summary): void {
            $mapper = $this->catalogMapper ?? throw new MoyskladConfigurationException('Маппер справочников МойСклад не настроен.');
            $this->importProduct($mapper->mapProduct($raw), $options, $summary);
        });
    }

    private function importEmployees(MoyskladImportOptions $options, MoyskladImportSummary $summary): void
    {
        $this->importRows('employee', 'сотрудника', $options, $summary, function (array $raw) use ($options, $summary): void {
            $mapper = $this->catalogMapper ?? throw new MoyskladConfigurationException('Маппер справочников МойСклад не настроен.');
            $this->importEmployee($mapper->mapEmployee($raw), $options, $summary);
        });
    }

    private function importContracts(MoyskladImportOptions $options, MoyskladImportSummary $summary): void
    {
        $this->importRows('contract', 'договора', $options, $summary, function (array $raw) use ($options, $summary): void {
            $mapper = $this->catalogMapper ?? throw new MoyskladConfigurationException('Маппер справочников МойСклад не настроен.');
            $this->importContract($mapper->mapContract($raw), $options, $summary);
        });
    }

    private function importProjects(MoyskladImportOptions $options, MoyskladImportSummary $summary): void
    {
        $this->importRows('project', 'проекта', $options, $summary, function (array $raw) use ($options, $summary): void {
            $mapper = $this->catalogMapper ?? throw new MoyskladConfigurationException('Маппер справочников МойСклад не настроен.');
            $this->importProject($mapper->mapProject($raw), $options, $summary);
        });
    }

    /**
     * @param callable(array<string, mixed>): void $handler
     */
    private function importRows(string $endpoint, string $label, MoyskladImportOptions $options, MoyskladImportSummary $summary, callable $handler, ?string $filter = null): void
    {
        $processed = 0;
        $query = $filter !== null && $filter !== '' ? ['filter' => $filter] : [];
        foreach ($this->client->fetchAll($endpoint, $query) as $raw) {
            if ($options->limit !== null && $processed >= $options->limit) {
                break;
            }
            $processed++;
            $rawId = $raw['id'] ?? null;
            $rawIdString = is_scalar($rawId) ? (string) $rawId : null;
            $this->logger->info(sprintf('Получена запись %s из МойСклад', $label), ['id' => $rawIdString]);
            try {
                $handler($raw);
            } catch (MoyskladMappingException $e) {
                $summary->addError();
                $this->logger->error(sprintf('Ошибка маппинга %s МойСклад', $label), ['id' => $rawIdString, 'error' => $e->getMessage()]);
            } catch (Throwable $e) {
                $summary->addError();
                $this->logger->error(sprintf('Ошибка импорта %s МойСклад', $label), ['id' => $rawIdString, 'error' => $e->getMessage()]);
            }
        }
    }

    private function importOrganization(MoyskladLegalEntityDto $dto, MoyskladImportOptions $options, MoyskladImportSummary $summary): void
    {
        $map = $this->mapRepository->findByMoyskladId(self::ENTITY_TYPE_LEGAL_ENTITY, $dto->externalId);
        if ($this->shouldSkip($map, $dto->hash, $options)) {
            $summary->addSkipped();
            $this->logger->info('Организация МойСклад не изменилась', ['externalId' => $dto->externalId]);
            return;
        }
        $finikId = $this->findExistingLegalEntityId($dto, $map);
        if ($finikId !== null) {
            if (!$options->dryRun) {
                $service = $this->legalEntityService ?? throw new MoyskladConfigurationException('Сервис юридических лиц не настроен.');
                $service->update($finikId, $dto->updateFields());
                $this->saveMap($map, self::ENTITY_TYPE_LEGAL_ENTITY, $dto->externalId, $dto->hash, $finikId);
            }
            $summary->addUpdated();
            $this->logger->info('Юридическое лицо обновлено из МойСклад', ['id' => $finikId, 'externalId' => $dto->externalId]);
            return;
        }
        if (!$options->dryRun) {
            $service = $this->legalEntityService ?? throw new MoyskladConfigurationException('Сервис юридических лиц не настроен.');
            $created = $service->create($dto->createFields());
            $finikId = (int) $created->getId();
            $this->saveMap($map, self::ENTITY_TYPE_LEGAL_ENTITY, $dto->externalId, $dto->hash, $finikId);
        }
        $summary->addImported();
        $this->logger->info('Юридическое лицо создано из МойСклад', ['externalId' => $dto->externalId]);
    }

    private function importProduct(MoyskladProductDto $dto, MoyskladImportOptions $options, MoyskladImportSummary $summary): void
    {
        $map = $this->mapRepository->findByMoyskladId(self::ENTITY_TYPE_PRODUCT, $dto->externalId);
        if ($this->shouldSkip($map, $dto->hash, $options)) {
            $summary->addSkipped();
            $this->logger->info('Товар МойСклад не изменился', ['externalId' => $dto->externalId]);
            return;
        }
        $finikId = $this->findExistingProductId($dto, $map);
        if ($finikId !== null) {
            if (!$options->dryRun) {
                $service = $this->productService ?? throw new MoyskladConfigurationException('Сервис товаров не настроен.');
                $service->update($finikId, $dto->updateFields());
                $this->saveMap($map, self::ENTITY_TYPE_PRODUCT, $dto->externalId, $dto->hash, $finikId);
            }
            $summary->addUpdated();
            $this->logger->info('Товар обновлён из МойСклад', ['id' => $finikId, 'externalId' => $dto->externalId]);
            return;
        }
        if (!$options->dryRun) {
            $service = $this->productService ?? throw new MoyskladConfigurationException('Сервис товаров не настроен.');
            $created = $service->create($dto->sku, $dto->name, $dto->unit, $dto->costPrice, $dto->salePrice, $dto->vatRate);
            $finikId = (int) $created->getId();
            $this->saveMap($map, self::ENTITY_TYPE_PRODUCT, $dto->externalId, $dto->hash, $finikId);
        }
        $summary->addImported();
        $this->logger->info('Товар создан из МойСклад', ['externalId' => $dto->externalId]);
    }

    private function importEmployee(MoyskladEmployeeDto $dto, MoyskladImportOptions $options, MoyskladImportSummary $summary): void
    {
        $map = $this->mapRepository->findByMoyskladId(self::ENTITY_TYPE_EMPLOYEE, $dto->externalId);
        if ($this->shouldSkip($map, $dto->hash, $options)) {
            $summary->addSkipped();
            $this->logger->info('Сотрудник МойСклад не изменился', ['externalId' => $dto->externalId]);
            return;
        }
        $finikId = $this->findExistingEmployeeId($dto, $map);
        if ($finikId !== null) {
            if (!$options->dryRun) {
                $service = $this->employeeService ?? throw new MoyskladConfigurationException('Сервис сотрудников не настроен.');
                $service->update($finikId, $dto->updateFields());
                $this->saveMap($map, self::ENTITY_TYPE_EMPLOYEE, $dto->externalId, $dto->hash, $finikId);
            }
            $summary->addUpdated();
            $this->logger->info('Сотрудник обновлён из МойСклад', ['id' => $finikId, 'externalId' => $dto->externalId]);
            return;
        }
        if (!$options->dryRun) {
            $service = $this->employeeService ?? throw new MoyskladConfigurationException('Сервис сотрудников не настроен.');
            $created = $service->create(
                $dto->fullName,
                $dto->position,
                $dto->hireDate,
                $dto->salary,
                $dto->currency,
                null,
                null,
                null,
                $dto->profileFields(),
            );
            $finikId = (int) $created->getId();
            $this->saveMap($map, self::ENTITY_TYPE_EMPLOYEE, $dto->externalId, $dto->hash, $finikId);
        }
        $summary->addImported();
        $this->logger->info('Сотрудник создан из МойСклад', ['externalId' => $dto->externalId]);
    }

    private function importContract(MoyskladContractDto $dto, MoyskladImportOptions $options, MoyskladImportSummary $summary): void
    {
        $counterpartyId = $this->resolveReferenceId(self::ENTITY_TYPE_COUNTERPARTY, $dto->counterpartyExternalId);
        if ($counterpartyId === null) {
            throw new MoyskladMappingException(sprintf('Не найден импортированный контрагент для договора %s.', $dto->number));
        }
        $map = $this->mapRepository->findByMoyskladId(self::ENTITY_TYPE_CONTRACT, $dto->externalId);
        if ($this->shouldSkip($map, $dto->hash, $options)) {
            $summary->addSkipped();
            $this->logger->info('Договор МойСклад не изменился', ['externalId' => $dto->externalId]);
            return;
        }
        $finikId = $this->findExistingContractId($dto, $map);
        if ($finikId !== null) {
            if (!$options->dryRun) {
                $service = $this->contractService ?? throw new MoyskladConfigurationException('Сервис договоров не настроен.');
                $service->update($finikId, $dto->updateFields($counterpartyId));
                $this->saveMap($map, self::ENTITY_TYPE_CONTRACT, $dto->externalId, $dto->hash, $finikId);
            }
            $summary->addUpdated();
            $this->logger->info('Договор обновлён из МойСклад', ['id' => $finikId, 'externalId' => $dto->externalId]);
            return;
        }
        if (!$options->dryRun) {
            $service = $this->contractService ?? throw new MoyskladConfigurationException('Сервис договоров не настроен.');
            $created = $service->create(
                $dto->number,
                $counterpartyId,
                $dto->signedAt,
                $dto->validFrom,
                $dto->validTo,
                $dto->amount,
                $dto->currency,
                $dto->subject,
                $dto->description,
            );
            $finikId = (int) $created->getId();
            $this->saveMap($map, self::ENTITY_TYPE_CONTRACT, $dto->externalId, $dto->hash, $finikId);
        }
        $summary->addImported();
        $this->logger->info('Договор создан из МойСклад', ['externalId' => $dto->externalId]);
    }

    private function importProject(MoyskladProjectDto $dto, MoyskladImportOptions $options, MoyskladImportSummary $summary): void
    {
        $map = $this->mapRepository->findByMoyskladId(self::ENTITY_TYPE_PROJECT, $dto->externalId);
        if ($this->shouldSkip($map, $dto->hash, $options)) {
            $summary->addSkipped();
            $this->logger->info('Проект МойСклад не изменился', ['externalId' => $dto->externalId]);
            return;
        }
        $customerId = $this->resolveReferenceId(self::ENTITY_TYPE_COUNTERPARTY, $dto->customerExternalId);
        $finikId = $this->findExistingProjectId($dto, $map);
        if ($finikId !== null) {
            if (!$options->dryRun) {
                $service = $this->projectService ?? throw new MoyskladConfigurationException('Сервис проектов не настроен.');
                $service->update($finikId, $dto->updateFields($customerId));
                $this->saveMap($map, self::ENTITY_TYPE_PROJECT, $dto->externalId, $dto->hash, $finikId);
            }
            $summary->addUpdated();
            $this->logger->info('Проект обновлён из МойСклад', ['id' => $finikId, 'externalId' => $dto->externalId]);
            return;
        }
        if (!$options->dryRun) {
            $service = $this->projectService ?? throw new MoyskladConfigurationException('Сервис проектов не настроен.');
            $created = $service->create(
                $dto->name,
                $dto->code,
                $dto->status,
                $dto->startsAt,
                $dto->endsAt,
                $dto->budgetAmount,
                $dto->currency,
                $customerId,
                null,
                $dto->description,
                $this->resolveCreatorUserId(),
            );
            $finikId = (int) $created->getId();
            $this->saveMap($map, self::ENTITY_TYPE_PROJECT, $dto->externalId, $dto->hash, $finikId);
        }
        $summary->addImported();
        $this->logger->info('Проект создан из МойСклад', ['externalId' => $dto->externalId]);
    }

    private function shouldSkip(?MoyskladImportMap $map, string $hash, MoyskladImportOptions $options): bool
    {
        return $map !== null && !$options->force && hash_equals($map->getHash(), $hash);
    }

    private function resolveReferenceId(string $entityType, ?string $externalId): ?int
    {
        if ($externalId === null) {
            return null;
        }
        $map = $this->mapRepository->findByMoyskladId($entityType, $externalId);
        $finikId = $map?->getFinikId();

        return $finikId;
    }

    private function findExistingLegalEntityId(MoyskladLegalEntityDto $dto, ?MoyskladImportMap $map): ?int
    {
        $finikId = $map?->getFinikId();
        if ($finikId !== null) {
            return $finikId;
        }
        $repository = $this->legalEntityRepository ?? throw new MoyskladConfigurationException('Репозиторий юридических лиц не настроен.');
        $byName = $repository->findByName($dto->name);
        if ($byName !== null) {
            return $byName->getId();
        }
        if ($dto->inn !== null) {
            $byInn = $repository->findByInn($dto->inn);
            if ($byInn !== null) {
                return $byInn->getId();
            }
        }

        return null;
    }

    private function findExistingProductId(MoyskladProductDto $dto, ?MoyskladImportMap $map): ?int
    {
        $finikId = $map?->getFinikId();
        if ($finikId !== null) {
            return $finikId;
        }
        $repository = $this->productRepository ?? throw new MoyskladConfigurationException('Репозиторий товаров не настроен.');
        $bySku = $repository->findBySku($dto->sku);

        return $bySku?->getId();
    }

    private function findExistingEmployeeId(MoyskladEmployeeDto $dto, ?MoyskladImportMap $map): ?int
    {
        $finikId = $map?->getFinikId();
        if ($finikId !== null) {
            return $finikId;
        }
        $repository = $this->employeeRepository ?? throw new MoyskladConfigurationException('Репозиторий сотрудников не настроен.');
        foreach ($repository->findAll(null, $dto->fullName) as $employee) {
            if ($employee->getFullName() === $dto->fullName) {
                return $employee->getId();
            }
        }

        return null;
    }

    private function findExistingContractId(MoyskladContractDto $dto, ?MoyskladImportMap $map): ?int
    {
        $finikId = $map?->getFinikId();
        if ($finikId !== null) {
            return $finikId;
        }
        $repository = $this->contractRepository ?? throw new MoyskladConfigurationException('Репозиторий договоров не настроен.');
        foreach ($repository->findAll() as $contract) {
            if ($contract->getNumber() === $dto->number) {
                return $contract->getId();
            }
        }

        return null;
    }

    private function findExistingProjectId(MoyskladProjectDto $dto, ?MoyskladImportMap $map): ?int
    {
        $finikId = $map?->getFinikId();
        if ($finikId !== null) {
            return $finikId;
        }
        $repository = $this->projectRepository ?? throw new MoyskladConfigurationException('Репозиторий проектов не настроен.');
        if ($dto->code !== null) {
            $byCode = $repository->findByCode($dto->code);
            if ($byCode !== null) {
                return $byCode->getId();
            }
        }
        $byName = $repository->findByName($dto->name);

        return $byName?->getId();
    }

    private function resolveCreatorUserId(): int
    {
        $repository = $this->userRepository ?? throw new MoyskladConfigurationException('Репозиторий пользователей не настроен.');
        $users = $repository->findAll();
        $user = $repository->findByEmail('admin@finik.local') ?? ($users[0] ?? null);
        if ($user === null) {
            throw new MoyskladConfigurationException('Не найден пользователь для создания проектов из МойСклад.');
        }

        return (int) $user->getId();
    }


    private function documentFilter(MoyskladImportOptions $options): string
    {
        $parts = [];
        if ($options->from !== null) {
            $parts[] = 'moment>=' . $options->from . ' 00:00:00';
        }
        if ($options->to !== null) {
            $parts[] = 'moment<=' . $options->to . ' 23:59:59';
        }

        return implode(';', $parts);
    }

    private function importInvoicesOut(MoyskladImportOptions $options, MoyskladImportSummary $summary): void
    {
        $this->importInvoices('invoiceout', 'invoiceOut', 'receivable', $options, $summary);
    }

    private function importInvoicesIn(MoyskladImportOptions $options, MoyskladImportSummary $summary): void
    {
        $this->importInvoices('invoicein', 'invoiceIn', 'payable', $options, $summary);
    }

    private function importInvoices(
        string $endpoint,
        string $label,
        string $kind,
        MoyskladImportOptions $options,
        MoyskladImportSummary $summary,
    ): void {
        $mapper = $this->documentMapper
            ?? throw new MoyskladConfigurationException('Маппер документов МойСклад не настроен.');

        $this->importRows(
            $endpoint,
            $label,
            $options,
            $summary,
            function (array $raw) use ($mapper, $kind, $options, $summary): void {
                $this->importInvoice($mapper->mapInvoice($raw, $kind), $options, $summary);
            },
            $this->documentFilter($options),
        );
    }

    private function importPaymentsIn(MoyskladImportOptions $options, MoyskladImportSummary $summary): void
    {
        $this->importPayments('paymentin', self::ENTITY_TYPE_PAYMENT_IN, 'income', $options, $summary);
    }

    private function importPaymentsOut(MoyskladImportOptions $options, MoyskladImportSummary $summary): void
    {
        $this->importPayments('paymentout', self::ENTITY_TYPE_PAYMENT_OUT, 'expense', $options, $summary);
    }

    private function importDemands(MoyskladImportOptions $options, MoyskladImportSummary $summary): void
    {
        $this->importPayments('demand', self::ENTITY_TYPE_DEMAND, 'income', $options, $summary);
    }

    private function importPayments(
        string $endpoint,
        string $entityType,
        string $direction,
        MoyskladImportOptions $options,
        MoyskladImportSummary $summary,
    ): void {
        $mapper = $this->documentMapper
            ?? throw new MoyskladConfigurationException('Маппер документов МойСклад не настроен.');

        $this->importRows(
            $endpoint,
            $endpoint,
            $options,
            $summary,
            function (array $raw) use ($mapper, $entityType, $direction, $options, $summary): void {
                $this->importPayment($mapper->mapPayment($raw), $entityType, $direction, $options, $summary);
            },
            $this->documentFilter($options),
        );
    }

    private function importInvoice(MoyskladInvoiceDto $dto, MoyskladImportOptions $options, MoyskladImportSummary $summary): void
    {
        $entityType = $dto->kind === 'receivable' ? self::ENTITY_TYPE_INVOICE_OUT : self::ENTITY_TYPE_INVOICE_IN;
        $map = $this->mapRepository->findByMoyskladId($entityType, $dto->externalId);
        if ($this->shouldSkip($map, $dto->hash, $options)) {
            $summary->addSkipped();
            $this->logger->info(sprintf('Счёт %s не изменился, пропуск', $dto->number), ['externalId' => $dto->externalId]);

            return;
        }

        $counterpartyId = $this->resolveReferenceId(self::ENTITY_TYPE_COUNTERPARTY, $dto->counterpartyExternalId);
        if ($counterpartyId === null) {
            throw new MoyskladMappingException(sprintf(
                'Для счёта %s не найден контрагент в Finik (agent=%s).',
                $dto->number,
                $dto->counterpartyExternalId ?? '—',
            ));
        }

        $contractId = null;
        if ($dto->contractExternalId !== null) {
            $contractId = $this->resolveReferenceId(self::ENTITY_TYPE_CONTRACT, $dto->contractExternalId);
            if ($contractId === null) {
                $summary->addWarning(sprintf(
                    'Договор %s для счёта %s не найден в Finik; счёт импортирован без договора.',
                    $dto->contractExternalId,
                    $dto->number,
                ));
            }
        }

        $legalEntityId = null;
        if ($dto->organizationExternalId !== null) {
            $legalEntityId = $this->resolveReferenceId(self::ENTITY_TYPE_LEGAL_ENTITY, $dto->organizationExternalId);
            if ($legalEntityId === null) {
                $summary->addWarning(sprintf(
                    'Юрлицо %s для счёта %s не найдено в Finik; счёт импортирован без юрлица.',
                    $dto->organizationExternalId,
                    $dto->number,
                ));
            }
        }

        $amount = $this->convertToBaseCurrency(
            $dto->amountKopecks,
            $dto->currency,
            $dto->exchangeRateKopecksPerUnit,
            $dto->issuedAt,
            $summary,
            sprintf('счёта %s', $dto->number),
        );
        if ($amount === null) {
            $summary->addSkipped();

            return;
        }

        $service = $this->invoiceService
            ?? throw new MoyskladConfigurationException('Сервис счетов не настроен для импорта МойСклад.');
        $finikId = $this->findExistingInvoiceId($dto, $map, $counterpartyId);
        $fields = [
            'number' => $dto->number,
            'counterpartyId' => $counterpartyId,
            'issuedAt' => $dto->issuedAt->format('Y-m-d'),
            'dueAt' => $dto->dueAt?->format('Y-m-d'),
            'amount' => $amount,
            'currency' => 'RUB',
            'contractId' => $contractId,
            'description' => $dto->description,
            'legalEntityId' => $legalEntityId,
        ];

        if ($finikId !== null) {
            if (!$options->dryRun) {
                $service->update($finikId, $fields);
                $this->saveMap($map, $entityType, $dto->externalId, $dto->hash, $finikId);
            }
            $summary->addUpdated();
            $this->logger->info(sprintf('Счёт %s обновлён в Finik', $dto->number), ['finikId' => $finikId]);

            return;
        }

        if ($options->dryRun) {
            $summary->addImported();
            $this->logger->info(sprintf('Счёт %s будет создан в Finik (dry-run)', $dto->number));

            return;
        }

        $created = $service->create(
            $dto->number,
            $counterpartyId,
            $dto->kind,
            $dto->issuedAt,
            $amount,
            $dto->dueAt,
            $contractId,
            'RUB',
            $dto->description,
            null,
            $legalEntityId,
        );
        $finikId = (int) $created->getId();
        $this->saveMap($map, $entityType, $dto->externalId, $dto->hash, $finikId);
        $summary->addImported();
        $this->logger->info(sprintf('Счёт %s создан в Finik', $dto->number), ['finikId' => $finikId]);
    }

    private function findExistingInvoiceId(MoyskladInvoiceDto $dto, ?MoyskladImportMap $map, int $counterpartyId): ?int
    {
        $repository = $this->invoiceRepository
            ?? throw new MoyskladConfigurationException('Репозиторий счетов не настроен для импорта МойСклад.');
        $mapFinikId = $map?->getFinikId();
        if ($mapFinikId !== null) {
            $byMap = $repository->findById($mapFinikId);
            if ($byMap !== null) {
                return (int) $byMap->getId();
            }
        }
        foreach ($repository->findByCounterparty($counterpartyId) as $invoice) {
            if ($invoice->getNumber() === $dto->number && $invoice->getKind() === $dto->kind) {
                return (int) $invoice->getId();
            }
        }

        return null;
    }

    private function importPayment(
        MoyskladPaymentDto $dto,
        string $entityType,
        string $direction,
        MoyskladImportOptions $options,
        MoyskladImportSummary $summary,
    ): void {
        $map = $this->mapRepository->findByMoyskladId($entityType, $dto->externalId);
        if ($this->shouldSkip($map, $dto->hash, $options)) {
            $summary->addSkipped();
            $this->logger->info(sprintf('Платёж %s не изменился, пропуск', $dto->externalId));

            return;
        }

        $amount = $this->convertToBaseCurrency(
            $dto->amountKopecks,
            $dto->currency,
            $dto->exchangeRateKopecksPerUnit,
            $dto->date,
            $summary,
            sprintf('платежа %s', $dto->externalId),
        );
        if ($amount === null) {
            $summary->addSkipped();

            return;
        }

        if ($amount <= 0) {
            $summary->addSkipped();
            $summary->addWarning(sprintf('Платёж %s пропущен: сумма равна нулю.', $dto->externalId));
            $this->logger->warning(sprintf('Платёж %s МойСклад пропущен: сумма равна нулю', $dto->externalId), ['id' => $dto->externalId]);

            return;
        }

        $description = $dto->description !== null ? mb_substr($dto->description, 0, 255) : null;

        $walletId = $this->resolveWalletId($dto, $summary);
        if ($walletId === null) {
            $summary->addSkipped();

            return;
        }

        $counterpartyId = null;
        if ($dto->counterpartyExternalId !== null) {
            $counterpartyId = $this->resolveReferenceId(self::ENTITY_TYPE_COUNTERPARTY, $dto->counterpartyExternalId);
            if ($counterpartyId === null) {
                $summary->addWarning(sprintf(
                    'Контрагент %s для платежа %s не найден в Finik; платёж импортирован без контрагента.',
                    $dto->counterpartyExternalId,
                    $dto->externalId,
                ));
            }
        }

        $projectId = null;
        if ($dto->projectExternalId !== null) {
            $projectId = $this->resolveReferenceId(self::ENTITY_TYPE_PROJECT, $dto->projectExternalId);
            if ($projectId === null) {
                $summary->addWarning(sprintf(
                    'Проект %s для платежа %s не найден в Finik; платёж импортирован без проекта.',
                    $dto->projectExternalId,
                    $dto->externalId,
                ));
            }
        }

        $repository = $this->transactionRepository
            ?? throw new MoyskladConfigurationException('Репозиторий операций не настроен для импорта МойСклад.');
        $service = $this->transactionService
            ?? throw new MoyskladConfigurationException('Сервис операций не настроен для импорта МойСклад.');
        $finikId = $map?->getFinikId();
        $existing = $finikId !== null ? $repository->findById($finikId) : null;
        if ($existing !== null && $finikId !== null) {
            if (!$options->dryRun) {
                $service->update(
                    $finikId,
                    amount: $amount,
                    date: $dto->date,
                    description: $description,
                    vatRate: $dto->vatRate,
                    vatIncluded: $dto->vatIncluded,
                    projectId: $projectId,
                    replaceProject: $projectId !== null,
                );
                $this->saveMap($map, $entityType, $dto->externalId, $dto->hash, $finikId);
            }
            $summary->addUpdated();
            $this->logger->info(sprintf('Платёж %s обновлён в Finik', $dto->externalId), ['finikId' => $finikId]);

            return;
        }

        if ($options->dryRun) {
            $summary->addImported();
            $this->logger->info(sprintf('Платёж %s будет создан в Finik (dry-run)', $dto->externalId));

            return;
        }

        $created = $direction === 'income'
            ? $service->createIncome(
                $walletId,
                $amount,
                $dto->date,
                null,
                $description,
                $dto->vatRate,
                $counterpartyId,
                $dto->vatIncluded,
                $projectId,
            )
            : $service->createExpense(
                $walletId,
                $amount,
                $dto->date,
                null,
                $description,
                $dto->vatRate,
                $counterpartyId,
                $dto->vatIncluded,
                $projectId,
            );
        $finikId = (int) $created->getId();
        $this->saveMap($map, $entityType, $dto->externalId, $dto->hash, $finikId);
        $summary->addImported();
        $this->logger->info(sprintf('Платёж %s создан в Finik', $dto->externalId), ['finikId' => $finikId]);
    }

    private function resolveWalletId(MoyskladPaymentDto $dto, MoyskladImportSummary $summary): ?int
    {
        $repository = $this->walletRepository
            ?? throw new MoyskladConfigurationException('Репозиторий кошельков не настроен для импорта МойСклад.');
        $rubWallets = [];
        $allWallets = $repository->findActive();
        foreach ($allWallets as $wallet) {
            if ($wallet->getCurrency() === 'RUB') {
                $rubWallets[] = $wallet;
            }
        }
        if ($rubWallets === []) {
            $rubWallets = $allWallets;
        }
        if ($rubWallets === []) {
            $summary->addWarning('Не найден активный кошелёк для импорта платежа МойСклад; платёж пропущен.');

            return null;
        }

        $names = [];
        if ($dto->storeName !== null && trim($dto->storeName) !== '') {
            $names[] = trim($dto->storeName);
        }
        if ($dto->organizationName !== null && trim($dto->organizationName) !== '') {
            $names[] = trim($dto->organizationName);
        }
        foreach ($names as $name) {
            foreach ($rubWallets as $wallet) {
                if (mb_strtolower($wallet->getName()) === mb_strtolower($name)) {
                    return (int) $wallet->getId();
                }
            }
        }

        $fallback = $rubWallets[0];
        foreach ($rubWallets as $wallet) {
            if ((int) $wallet->getId() < (int) $fallback->getId()) {
                $fallback = $wallet;
            }
        }
        if ($names !== []) {
            $summary->addWarning(sprintf(
                'Кошелёк для «%s» не найден по названию; платёж импортирован в кошелёк «%s».',
                implode(', ', $names),
                $fallback->getName(),
            ));
        }

        return (int) $fallback->getId();
    }

    private function convertToBaseCurrency(
        int $amountKopecks,
        string $currency,
        ?int $exchangeRateKopecksPerUnit,
        DateTimeImmutable $date,
        MoyskladImportSummary $summary,
        string $context,
    ): ?int {
        $currency = strtoupper(trim($currency));
        if ($currency === '' || $currency === 'RUB') {
            return $amountKopecks;
        }
        $service = $this->currencyService
            ?? throw new MoyskladConfigurationException('Сервис курсов валют не настроен для импорта МойСклад.');
        try {
            if ($service->getRate($currency, 'RUB', $date) !== null) {
                return $service->convert($amountKopecks, $currency, 'RUB', $date);
            }
        } catch (Throwable) {
            // Fallback to the rate provided by МойСклад below.
        }
        if ($exchangeRateKopecksPerUnit !== null && $exchangeRateKopecksPerUnit > 0) {
            return Rounding::halfUp($amountKopecks * $exchangeRateKopecksPerUnit, 100);
        }
        $summary->addWarning(sprintf(
            'Нет курса %s→RUB на %s для %s; запись пропущена.',
            $currency,
            $date->format('Y-m-d'),
            $context,
        ));

        return null;
    }

}
