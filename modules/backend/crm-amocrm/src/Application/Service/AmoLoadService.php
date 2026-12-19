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

namespace App\Module\Crm\Application\Service;

use App\Module\Contact\Domain\Entity\Contact;
use App\Module\Contact\Domain\Repository\ContactRepositoryInterface;
use App\Module\Counterparty\Domain\Entity\Counterparty;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\Deal\Domain\Entity\Deal;
use App\Module\Deal\Domain\Entity\DealComment;
use App\Module\Deal\Domain\Entity\DealPipeline;
use App\Module\Deal\Domain\Entity\DealStage;
use App\Module\Deal\Domain\Entity\DealTag;
use App\Module\Deal\Domain\Enum\DealStageGroup;
use App\Module\Deal\Domain\Enum\DealStatus;
use App\Module\Deal\Domain\Repository\DealCommentRepositoryInterface;
use App\Module\Deal\Domain\Repository\DealContactRepositoryInterface;
use App\Module\Deal\Domain\Repository\DealPipelineRepositoryInterface;
use App\Module\Deal\Domain\Repository\DealRepositoryInterface;
use App\Module\Deal\Domain\Repository\DealStageRepositoryInterface;
use App\Module\Deal\Domain\Repository\DealTagRepositoryInterface;
use App\Module\Inventory\Domain\Entity\Product;
use App\Module\Inventory\Domain\Repository\ProductRepositoryInterface;
use App\Module\Module\Application\Service\ModuleService;
use App\Module\Task\Domain\Entity\Task;
use App\Module\Task\Domain\Enum\TaskStatus;
use App\Module\Task\Domain\Repository\TaskRepositoryInterface;
use App\Module\Task\Domain\Repository\TaskStageRepositoryInterface;
use App\Module\Task\Domain\Repository\TaskWorkspaceRepositoryInterface;
use App\Shared\CustomField\Domain\Enum\CustomFieldEntityType;
use App\Shared\CustomField\Domain\Enum\CustomFieldType;
use App\Shared\CustomField\Domain\Service\CustomFieldServiceInterface;
use App\Shared\Domain\Money\Money;
use DateTimeImmutable;
use App\Module\Crm\Domain\Entity\AmoCall;
use App\Module\Crm\Domain\Entity\AmoCatalog;
use App\Module\Crm\Domain\Entity\AmoCatalogElement;
use App\Module\Crm\Domain\Entity\AmoCustomer;
use App\Module\Crm\Domain\Entity\AmoEntityMapping;
use App\Module\Crm\Domain\Entity\AmoEntityProduct;
use App\Module\Crm\Domain\Entity\AmoEvent;
use App\Module\Crm\Domain\Entity\AmoImportRun;
use App\Module\Crm\Domain\Entity\AmoPipelineMapping;
use App\Module\Crm\Domain\Entity\AmoRawEntity;
use App\Module\Crm\Domain\Entity\AmoStatusMapping;
use App\Module\Crm\Domain\Entity\AmoUnsorted;
use App\Shared\Amo\Domain\Enum\AmoImportEntityType;
use App\Module\Crm\Domain\Enum\AmoImportPhase;
use App\Module\Crm\Domain\Exception\AmoConnectionException;
use App\Module\Crm\Domain\Repository\AmoEntityMappingRepositoryInterface;
use App\Module\Crm\Domain\Repository\AmoEntityProductRepositoryInterface;
use App\Module\Crm\Domain\Repository\AmoCallRepositoryInterface;
use App\Module\Crm\Domain\Repository\AmoCatalogElementRepositoryInterface;
use App\Module\Crm\Domain\Repository\AmoCustomerCatalogRepositoryInterface;
use App\Module\Crm\Domain\Repository\AmoEventRepositoryInterface;
use App\Module\Crm\Domain\Repository\AmoImportRunRepositoryInterface;
use App\Module\Crm\Domain\Repository\AmoPipelineMappingRepositoryInterface;
use App\Module\Crm\Domain\Repository\AmoRawEntityRepositoryInterface;
use App\Module\Crm\Domain\Repository\AmoUnsortedRepositoryInterface;
use App\Module\Crm\Domain\Repository\CrmUserMappingRepositoryInterface;
use App\Module\Crm\Domain\Service\AmoConnectionServiceInterface;
use App\Module\Crm\Domain\Service\AmoRawStorageInterface;
use Throwable;

use function array_filter;
use function array_map;
use function array_merge;
use function array_unique;
use function array_values;
use function in_array;
use function is_array;
use function is_float;
use function is_int;
use function is_numeric;
use function is_string;
use function mb_strtolower;
use function mb_substr;
use function preg_match;
use function str_contains;
use function trim;

/**
 * Load-фаза: читает сохранённые raw-файлы и переносит их в доменные
 * сущности Finik. Никаких запросов к amoCRM на этом этапе нет.
 */
final readonly class AmoLoadService
{
    public function __construct(
        private AmoConnectionServiceInterface $connection,
        private AmoImportRunRepositoryInterface $runs,
        private AmoRawEntityRepositoryInterface $rawEntities,
        private AmoEntityMappingRepositoryInterface $mappings,
        private AmoEntityProductRepositoryInterface $entityProducts,
        private AmoPipelineMappingRepositoryInterface $pipelineMappings,
        private AmoRawStorageInterface $storage,
        private AmoPayloadReader $payloadReader,
        private CounterpartyRepositoryInterface $counterparties,
        private ContactRepositoryInterface $contacts,
        private DealPipelineRepositoryInterface $pipelines,
        private DealStageRepositoryInterface $stages,
        private DealRepositoryInterface $deals,
        private DealTagRepositoryInterface $dealTags,
        private DealContactRepositoryInterface $dealContacts,
        private DealCommentRepositoryInterface $dealComments,
        private TaskRepositoryInterface $tasks,
        private TaskStageRepositoryInterface $taskStages,
        private TaskWorkspaceRepositoryInterface $taskWorkspaces,
        private AmoCallRepositoryInterface $calls,
        private AmoEventRepositoryInterface $events,
        private AmoUnsortedRepositoryInterface $unsorted,
        private AmoCustomerCatalogRepositoryInterface $customerCatalogs,
        private AmoCatalogElementRepositoryInterface $catalogElements,
        private ProductRepositoryInterface $products,
        private ModuleService $modules,
        private CustomFieldServiceInterface $customFields,
        private CrmUserMappingRepositoryInterface $userMappings,
    ) {}

    /**
     * @param list<int> $excludeStatusIds
     */
    public function load(AmoImportEntityType $type, int $limit = 0, array $excludeStatusIds = []): AmoImportRun
    {
        $state = $this->connection->getState();
        if (!$state->configured || $state->accountId === null) {
            throw AmoConnectionException::notConfigured();
        }

        $accountId = (string) $state->accountId;

        $run = new AmoImportRun(AmoImportPhase::LOAD, $type->value, ['limit' => $limit]);
        $this->runs->save($run);
        $run->start();
        $this->runs->save($run);

        try {
            $raw = $this->rawEntities->findByType($accountId, $type->value, $limit);
            if ($type === AmoImportEntityType::LEADS && $excludeStatusIds !== []) {
                $raw = array_values(array_filter(
                    $raw,
                    function (AmoRawEntity $rawEntity) use ($excludeStatusIds): bool {
                        $payload = $this->storage->read($rawEntity->getStoragePath());
                        $statusId = $payload['status_id'] ?? null;

                        return !is_numeric($statusId) || !in_array((int) $statusId, $excludeStatusIds, true);
                    },
                ));
            }
            foreach ($raw as $rawEntity) {
                try {
                    $loaded = $this->loadOne($type, $rawEntity, $accountId, $run->getId());
                    if ($loaded) {
                        $run->addLoaded(1);
                    } else {
                        $run->addSkipped(1);
                    }
                } catch (Throwable $exception) {
                    $run->addFailed(1);
                    $run->noteError($rawEntity->getAmoId() . ': ' . $exception->getMessage());
                    $this->runs->save($run);
                }
            }

            $run->complete();
            $this->runs->save($run);

            return $run;
        } catch (Throwable $exception) {
            if ($run->getStatus()->value === 'running') {
                $run->fail($exception->getMessage());
                $this->runs->save($run);
            }

            throw $exception;
        }
    }

    /**
     * Повторно применяет маппинг пользователей к уже загруженным сделкам,
     * не выполняя полный re-import. Читает raw-сделки один раз.
     *
     * @return array{processed: int, mapped: int, updated: int}
     */
    public function applyUserMappings(): array
    {
        $state = $this->connection->getState();
        if (!$state->configured || $state->accountId === null) {
            throw AmoConnectionException::notConfigured();
        }

        $accountId = (string) $state->accountId;
        $mappedUsers = [];
        foreach ($this->userMappings->findByAccount($accountId) as $userMapping) {
            $finikUserId = $userMapping->getFinikUserId();
            if ($finikUserId !== null) {
                $mappedUsers[$userMapping->getAmoUserId()] = $finikUserId;
            }
        }

        $processed = 0;
        $mapped = 0;
        $updated = 0;

        foreach ($this->rawEntities->findByType($accountId, AmoImportEntityType::LEADS->value) as $rawEntity) {
            ++$processed;

            try {
                $payload = $this->storage->read($rawEntity->getStoragePath());
            } catch (Throwable) {
                continue;
            }

            $amoResponsibleId = $payload['responsible_user_id'] ?? null;
            if (!is_numeric($amoResponsibleId)) {
                continue;
            }

            $finikUserId = $mappedUsers[(int) $amoResponsibleId] ?? null;
            if ($finikUserId === null) {
                continue;
            }
            ++$mapped;

            $entityMapping = $this->mappings->findByAmo($accountId, 'leads', $rawEntity->getAmoId());
            $dealId = $entityMapping?->getFinikEntityId();
            if ($dealId === null) {
                continue;
            }

            $deal = $this->deals->findById($dealId);
            if ($deal === null || $deal->getResponsibleId() === $finikUserId) {
                continue;
            }

            $deal->changeResponsible($finikUserId);
            $this->deals->save($deal);
            ++$updated;
        }

        return ['processed' => $processed, 'mapped' => $mapped, 'updated' => $updated];
    }

    private function loadOne(
        AmoImportEntityType $type,
        AmoRawEntity $rawEntity,
        string $accountId,
        ?int $runId,
    ): bool {
        return match ($type) {
            AmoImportEntityType::PIPELINES => $this->loadPipeline($rawEntity, $accountId),
            AmoImportEntityType::CUSTOM_FIELDS => $this->loadCustomField($rawEntity),
            AmoImportEntityType::TAGS => $this->loadTag($rawEntity),
            AmoImportEntityType::COMPANIES => $this->loadCompany($rawEntity, $accountId, $runId),
            AmoImportEntityType::CONTACTS => $this->loadContact($rawEntity, $accountId, $runId),
            AmoImportEntityType::LEADS => $this->loadDeal($rawEntity, $accountId, $runId),
            AmoImportEntityType::TASKS => $this->loadTask($rawEntity, $accountId, $runId),
            AmoImportEntityType::NOTES => $this->loadNote($rawEntity, $accountId, $runId),
            AmoImportEntityType::CALLS => $this->loadCall($rawEntity, $accountId),
            AmoImportEntityType::EVENTS => $this->loadEvent($rawEntity, $accountId),
            AmoImportEntityType::UNSORTED => $this->loadUnsorted($rawEntity, $accountId, $runId),
            AmoImportEntityType::CUSTOMERS => $this->loadCustomer($rawEntity, $accountId),
            AmoImportEntityType::CATALOGS => $this->loadCatalog($rawEntity, $accountId),
            AmoImportEntityType::CATALOG_ELEMENTS => $this->loadCatalogElement($rawEntity, $accountId, $runId),
            default => throw new \RuntimeException('Load is not implemented for ' . $type->value . ' yet.'),
        };
    }

    private function loadCall(AmoRawEntity $rawEntity, string $accountId): bool
    {
        $payload = $this->storage->read($rawEntity->getStoragePath());
        $amoCallId = $rawEntity->getAmoId();
        $entityId = isset($payload['entity_id']) && is_numeric($payload['entity_id'])
            ? (int) $payload['entity_id']
            : null;
        $duration = isset($payload['duration']) && is_numeric($payload['duration'])
            ? (int) $payload['duration']
            : null;
        $responsible = isset($payload['responsible_user_id']) && is_numeric($payload['responsible_user_id'])
            ? (int) $payload['responsible_user_id']
            : null;
        $createdBy = isset($payload['created_by']) && is_numeric($payload['created_by'])
            ? (int) $payload['created_by']
            : null;
        $amoCreatedAt = $this->dateFromTimestamp($payload['created_at'] ?? null);

        $existing = $this->calls->find($accountId, $amoCallId);
        if ($existing !== null) {
            $existing->refresh(
                $payload,
                $this->stringValue($payload['entity_type'] ?? null),
                $entityId,
                $this->stringValue($payload['direction'] ?? null),
                $this->stringValue($payload['phone'] ?? null),
                $duration,
                $this->stringValue($payload['source'] ?? null),
                $this->stringValue($payload['call_result'] ?? null),
                $this->stringValue($payload['call_status'] ?? null),
                $responsible,
                $createdBy,
                $amoCreatedAt,
                $this->stringValue($payload['link'] ?? null),
            );
            $this->calls->save($existing);

            return false;
        }

        $call = new AmoCall(
            $accountId,
            $amoCallId,
            $payload,
            $this->stringValue($payload['entity_type'] ?? null),
            $entityId,
            $this->stringValue($payload['direction'] ?? null),
            $this->stringValue($payload['phone'] ?? null),
            $duration,
            $this->stringValue($payload['source'] ?? null),
            $this->stringValue($payload['call_result'] ?? null),
            $this->stringValue($payload['call_status'] ?? null),
            $responsible,
            $createdBy,
            $amoCreatedAt,
            $this->stringValue($payload['link'] ?? null),
        );
        $this->calls->save($call);

        return true;
    }

    private function loadEvent(AmoRawEntity $rawEntity, string $accountId): bool
    {
        $payload = $this->storage->read($rawEntity->getStoragePath());
        $amoEventId = $rawEntity->getAmoId();
        $type = $this->stringValue($payload['type'] ?? null) ?? 'unknown';
        $entityId = isset($payload['entity_id']) && is_numeric($payload['entity_id'])
            ? (int) $payload['entity_id']
            : null;
        $createdBy = isset($payload['created_by']) && is_numeric($payload['created_by'])
            ? (int) $payload['created_by']
            : null;
        $amoCreatedAt = $this->dateFromTimestamp($payload['created_at'] ?? null);
        $valueBefore = $this->arrayOrNull($payload['value_before'] ?? null);
        $valueAfter = $this->arrayOrNull($payload['value_after'] ?? null);

        $existing = $this->events->find($accountId, $amoEventId);
        if ($existing !== null) {
            $existing->refresh(
                $payload,
                $type,
                $this->stringValue($payload['entity_type'] ?? null),
                $entityId,
                $createdBy,
                $amoCreatedAt,
                $valueBefore,
                $valueAfter,
            );
            $this->events->save($existing);

            return false;
        }

        $event = new AmoEvent(
            $accountId,
            $amoEventId,
            $type,
            $payload,
            $this->stringValue($payload['entity_type'] ?? null),
            $entityId,
            $createdBy,
            $amoCreatedAt,
            $valueBefore,
            $valueAfter,
        );
        $this->events->save($event);

        return true;
    }

    private function loadUnsorted(AmoRawEntity $rawEntity, string $accountId, ?int $runId): bool
    {
        $payload = $this->storage->read($rawEntity->getStoragePath());
        $amoId = $rawEntity->getAmoId();
        $existing = $this->unsorted->find($accountId, $amoId);
        if ($existing !== null) {
            $existingDealId = $existing->getDealId();
            if ($existingDealId !== null && $this->deals->findById($existingDealId) !== null) {
                return false;
            }
        }

        [$pipelineId, $stageId] = $this->ensureUnsortedPipeline();
        $title = $this->unsortedTitle($payload, $amoId);
        $createdAt = $this->dateFromTimestamp($payload['created_at'] ?? null);
        $deal = new Deal(
            title: $title,
            pipelineId: $pipelineId,
            stageId: $stageId,
            amount: 0,
            currency: 'RUB',
            counterpartyId: $this->linkedEntityId($accountId, $payload, 'companies', ['company']),
            externalId: 'amocrm-unsorted:' . $amoId,
            status: DealStatus::Open,
            contactId: $this->linkedEntityId($accountId, $payload, 'contacts'),
            createdAt: $createdAt,
        );
        $this->deals->save($deal);

        $dealId = $deal->getId();
        if ($dealId === null) {
            throw new \RuntimeException('Unsorted deal was saved without id.');
        }

        $contactSync = $this->syncDealContacts($dealId, $accountId, $payload);
        $currentContactId = $deal->getContactId();
        if ($contactSync['mainContactId'] !== null
            && $currentContactId !== $contactSync['mainContactId']
            && (($currentContactId ?? 0) < 1 || $contactSync['explicitMain'])
        ) {
            $deal->linkContact($contactSync['mainContactId']);
            $this->deals->save($deal);
        }

        $this->syncDealTags($dealId, ['_embedded' => ['tags' => [['name' => 'amo:unsorted']]]]);
        $this->mappings->save(new AmoEntityMapping(
            accountId: $accountId,
            finikEntityType: 'deal',
            finikEntityId: $dealId,
            amoEntityType: 'unsorted',
            amoEntityId: $amoId,
            importRunId: $runId,
        ));

        $uid = $this->stringValue($payload['uid'] ?? null);
        $sourceId = $this->stringValue($payload['source_id'] ?? null);
        $sourceType = $this->stringValue($payload['source_type'] ?? null);
        $sourceName = $this->stringValue($payload['source_name'] ?? null);
        $category = $this->stringValue($payload['category'] ?? null);
        $amoPipelineId = isset($payload['pipeline_id']) && is_numeric($payload['pipeline_id'])
            ? (int) $payload['pipeline_id']
            : null;
        $amoCreatedAt = $this->dateFromTimestamp($payload['created_at'] ?? null);
        $amoUpdatedAt = $this->dateFromTimestamp($payload['updated_at'] ?? null);

        if ($existing === null) {
            $existing = new AmoUnsorted(
                accountId: $accountId,
                amoUnsortedId: $amoId,
                rawPayload: $payload,
                uid: $uid,
                sourceId: $sourceId,
                sourceType: $sourceType,
                sourceName: $sourceName,
                category: $category,
                amoPipelineId: $amoPipelineId,
                title: $title,
                amoCreatedAt: $amoCreatedAt,
                amoUpdatedAt: $amoUpdatedAt,
            );
        } else {
            $existing->refresh(
                $payload,
                $uid,
                $sourceId,
                $sourceType,
                $sourceName,
                $category,
                $amoPipelineId,
                $title,
                $amoCreatedAt,
                $amoUpdatedAt,
            );
        }

        $existing->markDeal($dealId);
        $this->unsorted->save($existing);

        return true;
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function ensureUnsortedPipeline(): array
    {
        $name = 'amoCRM: Неразобранное';
        $pipeline = null;
        foreach ($this->pipelines->findAll() as $candidate) {
            if ($candidate->getName() === $name) {
                $pipeline = $candidate;
                break;
            }
        }

        if ($pipeline === null) {
            $pipeline = new DealPipeline($name, false, $this->pipelines->maxSortOrder() + 10);
            $this->pipelines->save($pipeline);
        }
        $pipelineId = $pipeline->getId();
        if ($pipelineId === null) {
            throw new \RuntimeException('Unsorted pipeline was saved without id.');
        }

        $stages = $this->stages->findByPipeline($pipelineId);
        if ($stages === []) {
            $names = ['Новое', 'В работе', 'Закрыто'];
            foreach ($names as $sort => $stageName) {
                $this->stages->save(new DealStage($pipelineId, $stageName, $sort * 10));
            }
            $stages = $this->stages->findByPipeline($pipelineId);
        }

        $firstStage = $stages[0] ?? null;
        if ($firstStage === null) {
            throw new \RuntimeException('Unsorted pipeline has no stages.');
        }
        $stageId = $firstStage->getId() ?? throw new \RuntimeException('Unsorted stage has no id.');

        return [$pipelineId, $stageId];
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function unsortedTitle(array $payload, string $amoId): string
    {
        foreach (['contacts', 'companies'] as $type) {
            foreach ($this->payloadReader->items($payload, $type) as $item) {
                $name = $this->stringValue($item['name'] ?? null);
                if ($name !== null) {
                    return $name;
                }
            }
        }

        return $this->stringValue($payload['title'] ?? null)
            ?? $this->stringValue($payload['source_name'] ?? null)
            ?? ('amoCRM unsorted ' . $amoId);
    }

    private function loadCustomer(AmoRawEntity $rawEntity, string $accountId): bool
    {
        $payload = $this->storage->read($rawEntity->getStoragePath());
        $amoId = $rawEntity->getAmoId();
        $name = $this->stringValue($payload['name'] ?? null);
        $existing = $this->customerCatalogs->findCustomer($accountId, $amoId);

        if ($existing === null) {
            $existing = new AmoCustomer($accountId, $amoId, $payload, $name);
            $this->customerCatalogs->saveCustomer($existing);

            return true;
        }

        $existing->refresh($payload, $name, null);
        $this->customerCatalogs->saveCustomer($existing);

        return false;
    }

    private function loadCatalog(AmoRawEntity $rawEntity, string $accountId): bool
    {
        $payload = $this->storage->read($rawEntity->getStoragePath());
        $amoId = $rawEntity->getAmoId();
        $name = $this->stringValue($payload['name'] ?? null);
        $type = $this->stringValue($payload['type'] ?? null)
            ?? $this->stringValue($payload['catalog_type'] ?? null);
        $existing = $this->customerCatalogs->findCatalog($accountId, $amoId);

        if ($existing === null) {
            $existing = new AmoCatalog($accountId, $amoId, $payload, $name, $type);
            $this->customerCatalogs->saveCatalog($existing);

            return true;
        }

        $existing->refresh($payload, $name, $type);
        $this->customerCatalogs->saveCatalog($existing);

        return false;
    }

    private function loadCatalogElement(AmoRawEntity $rawEntity, string $accountId, ?int $runId): bool
    {
        $payload = $this->storage->read($rawEntity->getStoragePath());
        $catalogIdRaw = $payload['_catalog_id'] ?? null;
        $elementIdRaw = $payload['id'] ?? null;
        if (!is_numeric($catalogIdRaw) || (!is_int($elementIdRaw) && !is_string($elementIdRaw))) {
            throw new \RuntimeException('Catalog element payload has no catalog/id.');
        }

        $catalogId = (int) $catalogIdRaw;
        $elementId = trim((string) $elementIdRaw);
        $name = $this->stringValue($payload['name'] ?? null) ?? ('amoCRM element ' . $elementId);
        $existing = $this->catalogElements->find($accountId, $catalogId, $elementId);
        $productId = $existing?->getProductId();
        $catalogType = $this->stringValue($payload['_catalog_type'] ?? null);

        if ($productId === null && $catalogType === 'products' && $this->modules->isEnabled('inventory')) {
            $productId = $this->importProduct($accountId, $catalogId, $elementId, $name, $payload, $runId);
        }

        if ($existing === null) {
            $existing = new AmoCatalogElement($accountId, $catalogId, $elementId, $payload, $name, $productId);
            $this->catalogElements->save($existing);

            return true;
        }

        $existing->refresh($payload, $name);
        if ($productId !== null && $existing->getProductId() === null) {
            $existing->markProduct($productId);
        }
        $this->catalogElements->save($existing);

        return false;
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function importProduct(
        string $accountId,
        int $catalogId,
        string $elementId,
        string $name,
        array $payload,
        ?int $runId,
    ): ?int {
        $sku = $this->customFieldValue($payload, ['sku', 'article', 'артикул', 'vendor_code'])
            ?? ('AMO-' . $elementId);
        $sku = mb_substr($sku, 0, 64);

        $product = $this->products->findBySku($sku);
        if ($product === null) {
            $price = $this->customFieldValue($payload, ['price', 'цена']);
            if ($price === null && isset($payload['price']) && is_numeric($payload['price'])) {
                $price = (string) $payload['price'];
            }
            $salePrice = 0;
            try {
                $salePrice = Money::fromRubles($price ?? '0')->toKopecks();
            } catch (\InvalidArgumentException) {
                $salePrice = 0;
            }

            $vat = $this->customFieldValue($payload, ['vat', 'ндс']);
            $vatRate = $vat !== null && is_numeric($vat) ? max(0, min(100, (int) $vat)) : null;

            $product = new Product($sku, $name, 'шт', 0, $salePrice, $vatRate);
            $this->products->save($product);
        }

        $productId = $product->getId();
        if ($productId === null) {
            return null;
        }

        $this->mappings->save(new AmoEntityMapping(
            accountId: $accountId,
            finikEntityType: 'product',
            finikEntityId: $productId,
            amoEntityType: 'catalog_elements',
            amoEntityId: $catalogId . ':' . $elementId,
            importRunId: $runId,
        ));

        return $productId;
    }

    private function loadTask(AmoRawEntity $rawEntity, string $accountId, ?int $runId): bool
    {
        $payload = $this->storage->read($rawEntity->getStoragePath());
        $amoId = $rawEntity->getAmoId();

        $mapping = $this->mappings->findByAmo($accountId, 'tasks', $amoId);
        if ($mapping !== null) {
            $existing = $this->tasks->findById($mapping->getFinikEntityId());
            if ($existing !== null) {
                $mapping->touch($runId);
                $this->mappings->save($mapping);

                return false;
            }
            $this->mappings->delete($mapping);
        }

        $title = $this->stringValue($payload['text'] ?? null) ?? ('amoCRM task ' . $amoId);
        $completed = (bool) ($payload['is_completed'] ?? false);
        $dueDate = $this->dateFromTimestamp($payload['complete_till'] ?? null);

        [$entityType, $entityId] = $this->resolveTaskEntity(
            $accountId,
            $this->stringValue($payload['entity_type'] ?? null),
            $payload['entity_id'] ?? null,
        );

        $workspace = $this->taskWorkspaces->findDefault();
        $workspaceId = $workspace?->getId();
        $stageId = null;
        if ($workspace !== null && $workspaceId !== null) {
            if ($completed && $workspace->getDoneStageId() !== null) {
                $stageId = $workspace->getDoneStageId();
            } else {
                $stages = $this->taskStages->findByWorkspace($workspaceId);
                $stageId = $stages === [] ? null : $stages[0]->getId();
            }
        }

        $task = new Task(
            title: $title,
            status: $completed ? TaskStatus::Done : TaskStatus::Todo,
            dueDate: $dueDate,
            workspaceId: $workspaceId,
            stageId: $stageId,
            entityType: $entityType,
            entityId: $entityId,
        );
        $this->tasks->save($task);

        $taskId = $task->getId();
        if ($taskId === null) {
            throw new \RuntimeException('Task was saved without id.');
        }

        $this->mappings->save(new AmoEntityMapping(
            accountId: $accountId,
            finikEntityType: 'task',
            finikEntityId: $taskId,
            amoEntityType: 'tasks',
            amoEntityId: $amoId,
            importRunId: $runId,
        ));

        return true;
    }

    private function loadNote(AmoRawEntity $rawEntity, string $accountId, ?int $runId): bool
    {
        $payload = $this->storage->read($rawEntity->getStoragePath());
        $amoId = $rawEntity->getAmoId();

        $mapping = $this->mappings->findByAmo($accountId, 'notes', $amoId);
        if ($mapping !== null) {
            $mapping->touch($runId);
            $this->mappings->save($mapping);

            return false;
        }

        $parentType = $this->stringValue($payload['_parent_type'] ?? null);
        $parentId = $payload['_parent_id'] ?? null;
        if ($parentType === null || !is_numeric($parentId)) {
            throw new \RuntimeException('Note has no parent entity: ' . $amoId);
        }

        $parentMapping = $this->mappings->findByAmo($accountId, $parentType, (string) (int) $parentId);
        $finikEntityId = $parentMapping?->getFinikEntityId();
        if ($finikEntityId === null) {
            return false;
        }

        $content = $this->noteContent($payload);
        $createdAt = $this->dateFromTimestamp($payload['created_at'] ?? null);
        $noteHeader = '[amoCRM #' . (string) ($payload['id'] ?? '?');

        switch ($parentType) {
            case 'leads':
                $comment = new DealComment($finikEntityId, $content, null, $createdAt);
                $this->dealComments->save($comment);
                $finikType = 'deal_comment';
                break;
            case 'contacts':
                $contact = $this->contacts->findById($finikEntityId);
                if ($contact === null) {
                    return false;
                }
                if (!str_contains((string) $contact->getNotes(), $noteHeader)) {
                    $contact->changeNotes($this->appendNote($contact->getNotes(), $content));
                    $this->contacts->save($contact);
                }
                $finikType = 'contact_note';
                break;
            case 'companies':
                $counterparty = $this->counterparties->findById($finikEntityId);
                if ($counterparty === null) {
                    return false;
                }
                if (!str_contains((string) $counterparty->getNotes(), $noteHeader)) {
                    $counterparty->changeNotes($this->appendNote($counterparty->getNotes(), $content));
                    $this->counterparties->save($counterparty);
                }
                $finikType = 'counterparty_note';
                break;
            default:
                return false;
        }

        $this->mappings->save(new AmoEntityMapping(
            accountId: $accountId,
            finikEntityType: $finikType,
            finikEntityId: $finikEntityId,
            amoEntityType: 'notes',
            amoEntityId: $amoId,
            importRunId: $runId,
        ));

        return true;
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function noteContent(array $payload): string
    {
        $noteId = (string) ($payload['id'] ?? '?');
        $date = $this->dateFromTimestamp($payload['created_at'] ?? null);
        $noteType = $this->stringValue($payload['note_type'] ?? null) ?? 'note';
        $params = $payload['params'] ?? null;
        $text = '';
        if (is_array($params)) {
            $text = $this->stringValue($params['text'] ?? null)
                ?? $this->stringValue($params['service'] ?? null)
                ?? '';
        }

        if ($text === '') {
            $text = 'Тип примечания: ' . $noteType;
        }

        $header = '[amoCRM #' . $noteId;
        if ($date !== null) {
            $header .= ', ' . $date->format('d.m.Y H:i');
        }
        $header .= ']';

        return $header . "\n" . $text;
    }

    private function appendNote(?string $existing, string $note): string
    {
        return $existing === null || trim($existing) === '' ? $note : $existing . "\n\n" . $note;
    }

    /**
     * @return array{0: ?string, 1: ?int}
     */
    private function resolveTaskEntity(string $accountId, ?string $amoType, mixed $amoEntityId): array
    {
        if ($amoType === null || !is_numeric($amoEntityId)) {
            return [null, null];
        }

        $finikType = match ($amoType) {
            'leads' => 'deal',
            'contacts' => 'contact',
            'companies' => 'counterparty',
            'customers' => 'counterparty',
            default => null,
        };
        if ($finikType === null) {
            return [null, null];
        }

        $mapping = $this->mappings->findByAmo($accountId, $amoType, (string) (int) $amoEntityId);
        $entityId = $mapping?->getFinikEntityId();
        if ($entityId === null) {
            return [null, null];
        }

        return [$finikType, $entityId];
    }

    private function loadDeal(AmoRawEntity $rawEntity, string $accountId, ?int $runId): bool
    {
        $payload = $this->storage->read($rawEntity->getStoragePath());
        $amoId = $rawEntity->getAmoId();

        $mapping = $this->mappings->findByAmo($accountId, 'leads', $amoId);
        if ($mapping !== null) {
            $existing = $this->deals->findById($mapping->getFinikEntityId());
            if ($existing !== null) {
                $existingId = $existing->getId();
                if ($existingId !== null) {
                    [$pipelineId, $stage] = $this->resolveDealPipeline($accountId, $payload);
                    $status = match ($stage->getGroup()) {
                        DealStageGroup::Won => DealStatus::Won,
                        DealStageGroup::Lost => DealStatus::Lost,
                        default => DealStatus::Open,
                    };
                    $changed = false;
                    if ($existing->getStageId() !== $stage->getId()) {
                        $existing->changeStage($stage);
                        $changed = true;
                    }
                    if ($existing->getStatus() !== $status) {
                        $existing->changeStatus($status);
                        $changed = true;
                    }
                    $responsibleId = $this->resolveResponsibleId($accountId, $payload);
                    if ($responsibleId !== null && $existing->getResponsibleId() !== $responsibleId) {
                        $existing->changeResponsible($responsibleId);
                        $changed = true;
                    }
                    $counterpartyId = $this->linkedEntityId($accountId, $payload, 'companies', ['company']);
                    if ($existing->getCounterpartyId() === null && $counterpartyId !== null) {
                        $existing->linkCounterparty($counterpartyId);
                        $changed = true;
                    }
                    $contactSync = $this->syncDealContacts($existingId, $accountId, $payload);
                    $contactId = $contactSync['mainContactId'];
                    $currentContactId = $existing->getContactId();
                    if ($contactId !== null
                        && (($currentContactId ?? 0) < 1
                            || ($contactSync['explicitMain'] && $currentContactId !== $contactId))
                    ) {
                        $existing->linkContact($contactId);
                        $changed = true;
                    }
                    if ($changed) {
                        $this->deals->save($existing);
                    }

                    $this->syncDealTags($existingId, $payload);
                    $this->saveCustomFieldValues(CustomFieldEntityType::Deal, $existingId, $payload);
                    $this->syncDealProducts($accountId, $amoId, $payload);
                }
                $mapping->touch($runId);
                $this->mappings->save($mapping);

                return false;
            }
            $this->mappings->delete($mapping);
        }

        [$pipelineId, $stage] = $this->resolveDealPipeline($accountId, $payload);
        $amoIdInt = (int) $amoId;
        $title = $this->stringValue($payload['name'] ?? null) ?? ('amoCRM deal ' . $amoIdInt);
        $amount = 0;
        try {
            $amount = Money::fromRubles((string) ($payload['price'] ?? '0'))->toKopecks();
        } catch (\InvalidArgumentException) {
            $amount = 0;
        }
        $currency = $this->stringValue($payload['currency'] ?? null) ?? 'RUB';
        $currency = strtoupper($currency);
        if (preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
            $currency = 'RUB';
        }

        $counterpartyId = $this->linkedEntityId($accountId, $payload, 'companies', ['company']);
        $contactId = $this->linkedEntityId($accountId, $payload, 'contacts');
        $responsibleId = $this->resolveResponsibleId($accountId, $payload);
        $status = match ($stage->getGroup()) {
            DealStageGroup::Won => DealStatus::Won,
            DealStageGroup::Lost => DealStatus::Lost,
            default => DealStatus::Open,
        };
        $createdAt = $this->dateFromTimestamp($payload['created_at'] ?? null);

        $deal = new Deal(
            title: $title,
            pipelineId: $pipelineId,
            stageId: $stage->getId() ?? throw new \RuntimeException('Deal stage has no id.'),
            amount: $amount,
            currency: $currency,
            counterpartyId: $counterpartyId,
            externalId: 'amocrm:' . $accountId . ':' . $amoId,
            status: $status,
            contactId: $contactId,
            createdAt: $createdAt,
            responsibleId: $responsibleId,
        );
        $this->deals->save($deal);

        $dealId = $deal->getId();
        if ($dealId === null) {
            throw new \RuntimeException('Deal was saved without id.');
        }

        $contactSync = $this->syncDealContacts($dealId, $accountId, $payload);
        $currentContactId = $deal->getContactId();
        if ($contactSync['mainContactId'] !== null
            && $currentContactId !== $contactSync['mainContactId']
            && (($currentContactId ?? 0) < 1 || $contactSync['explicitMain'])
        ) {
            $deal->linkContact($contactSync['mainContactId']);
            $this->deals->save($deal);
        }

        $closedAt = $this->dateFromTimestamp($payload['closed_at'] ?? null);
        if ($closedAt !== null) {
            $deal->changeClosedAt($closedAt);
            $this->deals->save($deal);
        }

        $this->syncDealTags($dealId, $payload);
        $this->saveCustomFieldValues(CustomFieldEntityType::Deal, $dealId, $payload);
        $this->syncDealProducts($accountId, $amoId, $payload);

        $entityMapping = new AmoEntityMapping(
            accountId: $accountId,
            finikEntityType: 'deal',
            finikEntityId: $dealId,
            amoEntityType: 'leads',
            amoEntityId: $amoId,
            importRunId: $runId,
        );
        $this->mappings->save($entityMapping);

        return true;
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function resolveResponsibleId(string $accountId, array $payload): ?int
    {
        $amoUserId = $payload['responsible_user_id'] ?? null;
        if (!is_numeric($amoUserId)) {
            return null;
        }

        $amoUserId = (int) $amoUserId;
        if ($amoUserId < 1) {
            return null;
        }

        return $this->userMappings->findMappedFinikUserId($accountId, $amoUserId);
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{0: int, 1: DealStage}
     */
    private function resolveDealPipeline(string $accountId, array $payload): array
    {
        $pipelineId = null;
        $amoPipelineId = $payload['pipeline_id'] ?? null;
        $pipelineMapping = null;
        if (is_numeric($amoPipelineId)) {
            $pipelineMapping = $this->pipelineMappings->findPipeline($accountId, (int) $amoPipelineId);
            $pipelineId = $pipelineMapping?->getFinikPipelineId();
        }
        if ($pipelineId === null) {
            $default = $this->pipelines->findDefault();
            if ($default === null) {
                throw new \RuntimeException('No default deal pipeline configured.');
            }
            $defaultId = $default->getId();
            if ($defaultId === null) {
                throw new \RuntimeException('Default deal pipeline has no id.');
            }
            $pipelineId = $defaultId;
        }

        // Статусы amoCRM уникальны внутри воронки: один и тот же id может
        // встречаться в разных воронках. Ищем стадию только в той воронке,
        // к которой относится сделка.
        $stage = null;
        $amoStatusId = $payload['status_id'] ?? null;
        if ($pipelineMapping !== null && is_numeric($amoPipelineId) && is_numeric($amoStatusId)) {
            $statusMapping = $this->pipelineMappings->findStatus(
                $accountId,
                (int) $amoPipelineId,
                (int) $amoStatusId,
            );
            $stageId = $statusMapping?->getFinikStageId();
            $stage = $stageId === null ? null : $this->stages->findById($stageId);
            if ($stage !== null && $stage->getPipelineId() !== $pipelineId) {
                $stage = null;
            }
        }
        if ($stage === null) {
            $stages = $this->stages->findByPipeline($pipelineId);
            $stage = $stages[0] ?? null;
        }
        if ($stage === null) {
            throw new \RuntimeException('Deal pipeline has no stages: ' . $pipelineId);
        }

        return [$pipelineId, $stage];
    }

    /**
     * Переносит все связи сделки с контактами в `deal_contacts`.
     *
     * Контакты, которые ещё не загружены (нет mapping), пропускаются: сделка
     * не должна падать из-за неполного архива. Основной контакт возвращается
     * отдельно, чтобы обновить legacy-поле `deals.contact_id`.
     *
     * @param array<string, mixed> $payload
     * @return array{mainContactId: int|null, explicitMain: bool, unresolved: list<int>}
     */
    private function syncDealContacts(int $dealId, string $accountId, array $payload): array
    {
        $contacts = $this->payloadReader->contacts($payload);
        if ($contacts === []) {
            return ['mainContactId' => null, 'explicitMain' => false, 'unresolved' => []];
        }

        $links = [];
        $unresolved = [];
        $explicitMain = null;
        foreach ($contacts as $contact) {
            $mapping = $this->mappings->findByAmo($accountId, 'contacts', (string) $contact['id']);
            $contactId = $mapping?->getFinikEntityId();
            if ($contactId === null) {
                $unresolved[] = $contact['id'];
                continue;
            }

            if ($contact['is_main'] && $explicitMain === null) {
                $explicitMain = $contactId;
            }
            $links[] = ['contactId' => $contactId, 'isMain' => $contact['is_main']];
        }

        if ($links === []) {
            return ['mainContactId' => null, 'explicitMain' => false, 'unresolved' => $unresolved];
        }

        return [
            'mainContactId' => $this->dealContacts->syncForDeal($dealId, $links),
            'explicitMain' => $explicitMain !== null,
            'unresolved' => $unresolved,
        ];
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function syncDealTags(int $dealId, array $payload): void
    {
        $tagIds = [];
        $seen = [];
        foreach ($this->payloadReader->tags($payload) as $tag) {
            $name = $this->tagName($tag['name'] ?? null);
            if ($name === null || isset($seen[$name])) {
                continue;
            }
            $seen[$name] = true;

            $entity = $this->dealTags->findByName($name);
            if ($entity === null) {
                $entity = new DealTag($name, $this->tagColor($tag['color'] ?? null));
                $this->dealTags->save($entity);
            }
            $tagId = $entity->getId();
            if ($tagId !== null) {
                $tagIds[] = $tagId;
            }
        }

        if ($tagIds === []) {
            return;
        }

        // Не удаляем теги, выставленные вручную в Finik: импорт только добавляет
        // недостающие связи amoCRM.
        $tagIds = array_values(array_unique(array_merge(
            $this->dealTags->findTagIdsByDeal($dealId),
            $tagIds,
        )));
        $this->dealTags->syncTags($dealId, $tagIds);
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function syncDealProducts(string $accountId, string $amoEntityId, array $payload): void
    {
        foreach ($this->payloadReader->items($payload, 'catalog_elements') as $item) {
            $productId = $item['id'] ?? null;
            if (!is_int($productId) && !is_string($productId)) {
                continue;
            }
            $productId = trim((string) $productId);
            if ($productId === '') {
                continue;
            }

            $metadata = $item['metadata'] ?? null;
            if (!is_array($metadata)) {
                $metadata = [];
            }
            $quantity = $item['quantity'] ?? $metadata['quantity'] ?? null;
            if (is_float($quantity)) {
                $quantity = (string) $quantity;
            } else {
                $quantity = is_int($quantity) || is_string($quantity) ? trim((string) $quantity) : null;
            }
            if ($quantity === '') {
                $quantity = null;
            }

            $price = $this->customFieldValue($item, ['price', 'цена']);
            if ($price === null && isset($item['price']) && is_numeric($item['price'])) {
                $price = (string) $item['price'];
            }
            if ($price === null && isset($metadata['price']) && is_numeric($metadata['price'])) {
                $price = (string) $metadata['price'];
            }
            $priceKopecks = null;
            if ($price !== null) {
                try {
                    $priceKopecks = Money::fromRubles($price)->toKopecks();
                } catch (\InvalidArgumentException) {
                    $priceKopecks = null;
                }
            }

            $currency = $this->stringValue($item['currency'] ?? null);
            $currency = $currency === null ? null : strtoupper($currency);
            if ($currency !== null && preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
                $currency = null;
            }

            $name = $this->stringValue($item['name'] ?? null);
            $existing = $this->entityProducts->find($accountId, 'leads', $amoEntityId, $productId);
            if ($existing === null) {
                $existing = new AmoEntityProduct(
                    $accountId,
                    'leads',
                    $amoEntityId,
                    $productId,
                    $item,
                    $name,
                    $quantity,
                    $priceKopecks,
                    $currency,
                );
            } else {
                $existing->refresh($item, $name, $quantity, $priceKopecks, $currency);
            }
            $this->entityProducts->save($existing);
        }
    }

    /**
     * @param array<string, mixed> $payload
     * @param list<string> $aliases
     */
    private function linkedEntityId(
        string $accountId,
        array $payload,
        string $amoType,
        array $aliases = [],
    ): ?int {
        foreach ($this->payloadReader->items($payload, $amoType, $aliases) as $item) {
            $amoId = $item['id'] ?? null;
            if (!is_numeric($amoId)) {
                continue;
            }

            $mapping = $this->mappings->findByAmo($accountId, $amoType, (string) (int) $amoId);
            $finikId = $mapping?->getFinikEntityId();
            if ($finikId !== null) {
                return $finikId;
            }
        }

        return null;
    }

    private function dateFromTimestamp(mixed $timestamp): ?DateTimeImmutable
    {
        if (!is_numeric($timestamp) || (int) $timestamp <= 0) {
            return null;
        }

        return (new DateTimeImmutable())->setTimestamp((int) $timestamp);
    }

    private function loadPipeline(AmoRawEntity $rawEntity, string $accountId): bool
    {
        $payload = $this->storage->read($rawEntity->getStoragePath());
        $amoPipelineId = (int) $rawEntity->getAmoId();
        $name = $this->stringValue($payload['name'] ?? null) ?? ('amoCRM pipeline ' . $amoPipelineId);
        $sortOrder = is_numeric($payload['sort'] ?? null) ? (int) $payload['sort'] : 0;
        $created = false;

        $mapping = $this->pipelineMappings->findPipeline($accountId, $amoPipelineId);
        $mappedPipelineId = $mapping?->getFinikPipelineId();
        $pipeline = $mappedPipelineId === null ? null : $this->pipelines->findById($mappedPipelineId);

        if ($pipeline === null) {
            foreach ($this->pipelines->findAll() as $candidate) {
                if ($candidate->getName() === $name) {
                    $pipeline = $candidate;
                    break;
                }
            }
        }

        if ($pipeline === null) {
            $pipeline = new DealPipeline($name, false, $sortOrder);
            $this->pipelines->save($pipeline);
            $created = true;
        }

        $pipelineId = $pipeline->getId();
        if ($pipelineId === null) {
            throw new \RuntimeException('Deal pipeline was saved without id.');
        }

        if ($mapping === null) {
            $mapping = new AmoPipelineMapping($accountId, $amoPipelineId, $name);
        }
        if ($mapping->getFinikPipelineId() === null) {
            $mapping->linkFinik($pipelineId);
            $this->pipelineMappings->savePipeline($mapping);
        }

        // Reference-выгрузка pipelines отдаёт stages в корне (`statuses`),
        // а не в `_embedded`, как остальные сущности.
        $statuses = $payload['statuses'] ?? $payload['_embedded']['statuses'] ?? null;
        if (is_array($statuses)) {
            foreach ($statuses as $status) {
                if (!is_array($status)) {
                    continue;
                }

                /** @var array<string, mixed> $status */
                $this->loadStatus($accountId, $amoPipelineId, $pipelineId, $status);
            }
        }

        return $created;
    }

    /**
     * @param array<string, mixed> $status
     */
    private function loadStatus(string $accountId, int $amoPipelineId, int $finikPipelineId, array $status): void
    {
        $amoStatusId = $status['id'] ?? null;
        if (!is_numeric($amoStatusId)) {
            return;
        }
        $amoStatusId = (int) $amoStatusId;
        $name = $this->stringValue($status['name'] ?? null) ?? ('amoCRM status ' . $amoStatusId);
        $sortOrder = is_numeric($status['sort'] ?? null) ? (int) $status['sort'] : 0;
        $color = $this->stringValue($status['color'] ?? null) ?? DealStage::DEFAULT_COLOR;
        // `type` в amoCRM означает «неразобранное» (1), а не «успешно/провал».
        // Закрытые статусы приходят с общими id 142/143 (или по названию).
        $lowerName = mb_strtolower($name);
        $group = match (true) {
            $amoStatusId === 142 || str_contains($lowerName, 'успешно реализовано') => DealStageGroup::Won,
            $amoStatusId === 143
                || str_contains($lowerName, 'закрыто и не реализовано')
                || str_contains($lowerName, 'спам') => DealStageGroup::Lost,
            default => DealStageGroup::Open,
        };

        $mapping = $this->pipelineMappings->findStatus($accountId, $amoPipelineId, $amoStatusId);
        $mappedStageId = $mapping?->getFinikStageId();
        $stage = $mappedStageId === null ? null : $this->stages->findById($mappedStageId);
        if ($stage !== null && $stage->getPipelineId() !== $finikPipelineId) {
            $stage = null;
        }

        if ($stage === null) {
            $stage = new DealStage($finikPipelineId, $name, $sortOrder, $color, $group);
            $this->stages->save($stage);
        } elseif ($stage->getGroup() !== $group) {
            $stage->changeGroup($group);
            $this->stages->save($stage);
        }

        $stageId = $stage->getId();
        if ($stageId === null) {
            throw new \RuntimeException('Deal stage was saved without id.');
        }

        if ($mapping === null) {
            $mapping = new AmoStatusMapping($accountId, $amoPipelineId, $amoStatusId, $name);
        }
        if ($mapping->getFinikStageId() !== $stageId) {
            $mapping->linkFinik($stageId);
            $this->pipelineMappings->saveStatus($mapping);
        }
    }

    /**
     * Создаёт определение дополнительного поля. Код детерминированно
     * выводится из `field_code` (или id), поэтому повторный запуск не создаёт
     * дубликаты, а значения следующих проходов уже находят это поле.
     */
    private function loadCustomField(AmoRawEntity $rawEntity): bool
    {
        $payload = $this->storage->read($rawEntity->getStoragePath());
        $entityType = match ($this->stringValue($payload['_entity_type'] ?? null)) {
            'leads' => CustomFieldEntityType::Deal,
            'contacts' => CustomFieldEntityType::Contact,
            'companies' => CustomFieldEntityType::Counterparty,
            default => null,
        };
        if ($entityType === null) {
            return false;
        }

        $fieldId = is_numeric($payload['id'] ?? null) ? (int) $payload['id'] : 0;
        $code = $this->customFieldCode($payload['field_code'] ?? null, $fieldId);
        foreach ($this->customFields->definitions($entityType) as $definition) {
            if ($definition->getCode() === $code) {
                return false;
            }
        }

        $type = $this->customFieldType($payload['type'] ?? null);
        if ($type === null) {
            return false;
        }
        $options = $this->customFieldOptions($payload['enums'] ?? null);
        if (($type === CustomFieldType::Select || $type === CustomFieldType::Multiselect) && $options === []) {
            return false;
        }

        $name = $this->stringValue($payload['name'] ?? null) ?? ('amoCRM field ' . $fieldId);
        $sortOrder = is_numeric($payload['sort'] ?? null) ? (int) $payload['sort'] : null;

        try {
            $this->customFields->create($entityType, [
                'code' => $code,
                'name' => mb_substr($name, 0, 255),
                'type' => $type->value,
                'options' => $options === [] ? null : $options,
                'sortOrder' => $sortOrder,
            ]);
        } catch (Throwable) {
            return false;
        }

        return true;
    }

    private function customFieldCode(mixed $rawCode, int $fieldId): string
    {
        $code = is_string($rawCode) ? mb_strtolower(trim($rawCode)) : '';
        $code = preg_replace('/[^a-z0-9_]+/', '_', $code) ?? '';
        $code = trim($code, '_');
        if ($code === '' || preg_match('/^[a-z]/', $code) !== 1) {
            $code = 'amo_' . ($code === '' ? 'field_' . $fieldId : $code);
        }

        return mb_substr($code, 0, 64);
    }

    private function customFieldType(mixed $rawType): ?CustomFieldType
    {
        return match ($this->stringValue($rawType)) {
            'text', 'url' => CustomFieldType::Text,
            'textarea', 'streetaddress' => CustomFieldType::Textarea,
            'numeric' => CustomFieldType::Number,
            'monetary' => CustomFieldType::Money,
            'checkbox' => CustomFieldType::Boolean,
            'date' => CustomFieldType::Date,
            'date_time' => CustomFieldType::Datetime,
            'select', 'radiobutton' => CustomFieldType::Select,
            'multiselect' => CustomFieldType::Multiselect,
            default => null,
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function customFieldOptions(mixed $raw): array
    {
        if (!is_array($raw)) {
            return [];
        }

        $options = [];
        $seen = [];
        foreach ($raw as $item) {
            if (!is_array($item)) {
                continue;
            }
            $value = $this->stringValue($item['value'] ?? null);
            if ($value === null || isset($seen[$value])) {
                continue;
            }
            $seen[$value] = true;
            $options[] = ['value' => $value, 'label' => $value];
        }

        return $options;
    }

    /**
     * Справочник тегов amoCRM переносится в общий каталог тегов сделок.
     * Имя — ключ идемпотентности; цвет заполняется только у новых тегов,
     * чтобы не перетирать ручные настройки.
     */
    private function loadTag(AmoRawEntity $rawEntity): bool
    {
        $payload = $this->storage->read($rawEntity->getStoragePath());
        $name = $this->tagName($payload['name'] ?? null);
        if ($name === null) {
            return false;
        }

        $existing = $this->dealTags->findByName($name);
        if ($existing !== null) {
            $color = $this->tagColor($payload['color'] ?? null);
            if ($existing->getColor() === null && $color !== null) {
                $existing->changeColor($color);
                $this->dealTags->save($existing);
            }

            return false;
        }

        $this->dealTags->save(new DealTag(
            name: $name,
            color: $this->tagColor($payload['color'] ?? null),
            sortOrder: $this->dealTags->maxSortOrder() + 1,
        ));

        return true;
    }

    private function loadCompany(AmoRawEntity $rawEntity, string $accountId, ?int $runId): bool
    {
        $payload = $this->storage->read($rawEntity->getStoragePath());
        $amoId = $rawEntity->getAmoId();
        $name = $this->stringValue($payload['name'] ?? null);
        $inn = $this->customFieldValue($payload, ['INN', 'INN_LEGAL', 'ИНН']);
        $kpp = $this->customFieldValue($payload, ['KPP', 'КПП']);
        $ogrn = $this->customFieldValue($payload, ['OGRN', 'ОГРН']);
        $email = $this->customFieldValue($payload, ['EMAIL', 'Email', 'Почта']);
        $phone = $this->customFieldValue($payload, ['PHONE', 'Phone', 'Телефон']);
        $tags = $this->payloadReader->tagNames($payload);

        $mapping = $this->mappings->findByAmo($accountId, 'companies', $amoId);
        if ($mapping !== null) {
            $counterparty = $this->counterparties->findById($mapping->getFinikEntityId());
            if ($counterparty !== null) {
                if ($tags !== [] && $counterparty->getTags() === []) {
                    $counterparty->changeTags($tags);
                    $this->counterparties->save($counterparty);
                }
                $counterpartyId = $counterparty->getId();
                if ($counterpartyId !== null) {
                    $this->saveCustomFieldValues(CustomFieldEntityType::Counterparty, $counterpartyId, $payload);
                }
                $mapping->touch($runId);
                $this->mappings->save($mapping);

                return true;
            }

            $this->mappings->delete($mapping);
        }

        $counterparty = $this->counterparties->findByInn($inn)
            ?? $this->counterparties->findByName($name);
        // Одноимённые компании amoCRM не должны схлопываться в одного
        // контрагента: если найденная запись уже привязана к другой компании,
        // создаём отдельного контрагента.
        if ($counterparty !== null) {
            $matchedId = $counterparty->getId();
            $matchedMapping = $matchedId === null
                ? null
                : $this->mappings->findByFinik($accountId, 'counterparty', $matchedId);
            if ($matchedMapping !== null && $matchedMapping->getAmoEntityId() !== $amoId) {
                $counterparty = null;
            }
        }
        $created = false;

        if ($counterparty === null) {
            $counterparty = new Counterparty(
                name: $name ?? ('amoCRM company ' . $amoId),
                inn: $inn,
                kpp: $kpp,
                ogrn: $ogrn,
                notes: null,
                email: $email,
                phone: preg_replace('/[^0-9+]/', '', $phone ?? '') ?: null,
                isCustomer: true,
                tags: $tags,
            );
            $this->counterparties->save($counterparty);
            $created = true;
        } elseif ($tags !== [] && $counterparty->getTags() === []) {
            $counterparty->changeTags($tags);
            $this->counterparties->save($counterparty);
        }

        $id = $counterparty->getId();
        if ($id === null) {
            throw new \RuntimeException('Counterparty was saved without id.');
        }

        $this->saveCustomFieldValues(CustomFieldEntityType::Counterparty, $id, $payload);

        $this->mappings->save(new AmoEntityMapping(
            accountId: $accountId,
            finikEntityType: 'counterparty',
            finikEntityId: $id,
            amoEntityType: 'companies',
            amoEntityId: $amoId,
            importRunId: $runId,
        ));

        return $created;
    }

    private function loadContact(AmoRawEntity $rawEntity, string $accountId, ?int $runId): bool
    {
        $payload = $this->storage->read($rawEntity->getStoragePath());
        $amoId = $rawEntity->getAmoId();
        $fullName = $this->stringValue($payload['name'] ?? null) ?? ('amoCRM contact ' . $amoId);
        $position = $this->customFieldValue($payload, ['POSITION', 'Должность']);
        $email = $this->customFieldValue($payload, ['EMAIL', 'Email', 'Почта']);
        $phone = $this->customFieldValue($payload, ['PHONE', 'Phone', 'Телефон']);
        $phone = $phone === null ? null : (preg_replace('/[^0-9+]/', '', $phone) ?: null);
        $tags = $this->payloadReader->tagNames($payload);
        $counterpartyId = $this->linkedEntityId($accountId, $payload, 'companies', ['company']);

        $mapping = $this->mappings->findByAmo($accountId, 'contacts', $amoId);
        if ($mapping !== null) {
            $contact = $this->contacts->findById($mapping->getFinikEntityId());
            if ($contact !== null) {
                $changed = false;
                if ($contact->getCounterpartyId() === null && $counterpartyId !== null) {
                    $contact->linkCounterparty($counterpartyId);
                    $changed = true;
                }
                if ($contact->getTags() === [] && $tags !== []) {
                    $contact->changeTags($tags);
                    $changed = true;
                }
                if ($changed) {
                    $this->contacts->save($contact);
                }
                $contactId = $contact->getId();
                if ($contactId !== null) {
                    $this->saveCustomFieldValues(CustomFieldEntityType::Contact, $contactId, $payload);
                }
                $mapping->touch($runId);
                $this->mappings->save($mapping);

                return true;
            }

            $this->mappings->delete($mapping);
        }

        $contact = ($email === null ? null : $this->contacts->findByEmail($email))
            ?? ($phone === null ? null : $this->contacts->findByPhone($phone));
        // Аналогично компаниям: не переиспользуем контакт, уже привязанный
        // к другому контакту amoCRM.
        if ($contact !== null) {
            $matchedId = $contact->getId();
            $matchedMapping = $matchedId === null
                ? null
                : $this->mappings->findByFinik($accountId, 'contact', $matchedId);
            if ($matchedMapping !== null && $matchedMapping->getAmoEntityId() !== $amoId) {
                $contact = null;
            }
        }
        $created = false;

        if ($contact === null) {
            $contact = new Contact(
                fullName: $fullName,
                position: $position,
                phone: $phone,
                email: $email,
                counterpartyId: $counterpartyId,
                tags: $tags,
            );
            $this->contacts->save($contact);
            $created = true;
        } elseif ($contact->getCounterpartyId() === null && $counterpartyId !== null) {
            $contact->linkCounterparty($counterpartyId);
            $this->contacts->save($contact);
        }

        $id = $contact->getId();
        if ($id === null) {
            throw new \RuntimeException('Contact was saved without id.');
        }

        $this->saveCustomFieldValues(CustomFieldEntityType::Contact, $id, $payload);

        $this->mappings->save(new AmoEntityMapping(
            accountId: $accountId,
            finikEntityType: 'contact',
            finikEntityId: $id,
            amoEntityType: 'contacts',
            amoEntityId: $amoId,
            importRunId: $runId,
        ));

        return $created;
    }

    /**
     * @param list<string> $codes
     */
    /**
     * Переносит значения дополнительных полей, для которых в Finik уже
     * заведено поле с тем же кодом. Новые определения не создаём: это
     * отдельный этап, а сырой JSON всё равно остаётся в архиве.
     *
     * @param array<string, mixed> $payload
     */
    private function saveCustomFieldValues(CustomFieldEntityType $entityType, int $entityId, array $payload): void
    {
        $rawFields = $payload['custom_fields_values'] ?? null;
        if (!is_array($rawFields)) {
            return;
        }

        $definitions = [];
        foreach ($this->customFields->definitions($entityType) as $definition) {
            $definitions[$definition->getCode()] = $definition->getType();
        }
        if ($definitions === []) {
            return;
        }

        $values = [];
        foreach ($rawFields as $field) {
            if (!is_array($field)) {
                continue;
            }
            $code = $this->stringValue($field['field_code'] ?? null);
            if ($code === null || !isset($definitions[$code])) {
                continue;
            }

            $value = $this->convertCustomFieldValue($definitions[$code], $field);
            if ($value !== null) {
                $values[$code] = $value;
            }
        }

        if ($values === []) {
            return;
        }

        try {
            $this->customFields->saveValues($entityType, $entityId, $values);
        } catch (Throwable) {
            // Неконвертируемое значение не должно останавливать миграцию:
            // исходный JSON сохранён в raw-архиве.
        }
    }

    /**
     * @param array<array-key, mixed> $field
     */
    private function convertCustomFieldValue(CustomFieldType $type, array $field): mixed
    {
        $rawValues = $field['values'] ?? null;
        if (!is_array($rawValues) || $rawValues === []) {
            return null;
        }

        $items = [];
        foreach ($rawValues as $item) {
            if (is_array($item) && array_key_exists('value', $item)) {
                $items[] = $item['value'];
            }
        }
        if ($items === []) {
            return null;
        }

        return match ($type) {
            CustomFieldType::Money => $this->moneyValue($items[0]),
            CustomFieldType::Date => $this->dateValue($items[0], 'Y-m-d'),
            CustomFieldType::Datetime => $this->dateValue($items[0], DATE_ATOM),
            CustomFieldType::Select => $this->scalarString($items[0]),
            CustomFieldType::Multiselect => array_values(array_filter(
                array_map(fn(mixed $item): ?string => $this->scalarString($item), $items),
                static fn(?string $item): bool => $item !== null,
            )),
            CustomFieldType::Boolean => is_bool($items[0]) ? (int) $items[0] : (int) (bool) $items[0],
            CustomFieldType::Integer, CustomFieldType::Reference => is_numeric($items[0]) ? (int) $items[0] : null,
            CustomFieldType::Number => $this->scalarString($items[0]),
            CustomFieldType::Text, CustomFieldType::Textarea => $this->scalarString($items[0]),
        };
    }

    private function moneyValue(mixed $value): ?int
    {
        if (!is_scalar($value)) {
            return null;
        }

        try {
            return Money::fromRubles((string) $value)->toKopecks();
        } catch (\InvalidArgumentException) {
            return null;
        }
    }

    private function dateValue(mixed $value, string $format): ?string
    {
        if (!is_numeric($value)) {
            return null;
        }
        $timestamp = (int) $value;
        if ($timestamp <= 0) {
            return null;
        }

        return (new DateTimeImmutable('@' . $timestamp))->format($format);
    }

    private function scalarString(mixed $value): ?string
    {
        if (!is_scalar($value)) {
            return null;
        }
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    private function customFieldValue(array $payload, array $codes): ?string
    {
        $fields = $payload['custom_fields_values'] ?? null;
        if (!is_array($fields)) {
            return null;
        }

        $normalized = array_map(static fn(string $code): string => mb_strtolower($code), $codes);

        foreach ($fields as $field) {
            if (!is_array($field)) {
                continue;
            }
            $fieldCode = $this->stringValue($field['field_code'] ?? null);
            $fieldName = $this->stringValue($field['field_name'] ?? null);
            $haystack = mb_strtolower(trim(($fieldCode ?? '') . ' ' . ($fieldName ?? '')));
            $matched = false;
            foreach ($normalized as $code) {
                if ($code !== '' && str_contains($haystack, $code)) {
                    $matched = true;
                    break;
                }
            }
            if (!$matched) {
                continue;
            }

            $values = $field['values'] ?? null;
            if (!is_array($values)) {
                continue;
            }
            foreach ($values as $value) {
                if (!is_array($value)) {
                    continue;
                }
                $raw = $value['value'] ?? null;
                if (is_string($raw) && trim($raw) !== '') {
                    return trim($raw);
                }
                if (is_numeric($raw)) {
                    return (string) $raw;
                }
            }
        }

        return null;
    }

    private function tagName(mixed $value): ?string
    {
        $name = $this->stringValue($value);
        if ($name === null) {
            return null;
        }

        // Колонка deal_tags.name — varchar(64); длинные имена amoCRM
        // обрезаем, чтобы загрузка не падала на ограничении БД.
        return mb_substr($name, 0, 64);
    }

    private function tagColor(mixed $value): ?string
    {
        $color = $this->stringValue($value);

        return $color !== null && preg_match('/^#[0-9A-Fa-f]{6}$/', $color) === 1 ? $color : null;
    }

    /**
     * @return array<array-key, mixed>|null
     */
    private function arrayOrNull(mixed $value): ?array
    {
        return is_array($value) ? $value : null;
    }

    private function stringValue(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }
}
