<?php

declare(strict_types=1);

namespace App\Module\Deal\Application\Service;

use App\Module\Audit\Domain\Enum\AuditAction;
use App\Module\Audit\Domain\Service\AuditServiceInterface;
use App\Module\Auth\Domain\Repository\UserRepositoryInterface;
use App\Module\Contract\Domain\Repository\ContractRepositoryInterface;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\Currency\Domain\Repository\CurrencyRepositoryInterface;
use App\Module\Deal\Domain\Entity\Deal;
use App\Module\Deal\Domain\Entity\DealStage;
use App\Module\Deal\Domain\Enum\DealStatus;
use App\Module\Deal\Domain\Exception\DealNotFoundException;
use App\Module\Deal\Domain\Exception\DealValidationException;
use App\Module\Deal\Domain\Repository\DealPipelineRepositoryInterface;
use App\Module\Deal\Domain\Repository\DealRepositoryInterface;
use App\Module\Deal\Domain\Repository\DealStageRepositoryInterface;
use App\Module\Deal\Domain\Repository\DealTagLinkRepositoryInterface;
use App\Module\Deal\Domain\Repository\DealTagRepositoryInterface;
use App\Module\Deal\Domain\Repository\DealTypeRepositoryInterface;
use App\Module\Deal\Domain\Service\DealCurrencyConverterInterface;
use App\Module\Deal\Domain\Service\DealCustomFieldServiceInterface;
use App\Module\Deal\Domain\Service\DealServiceInterface;
use App\Module\Deal\Domain\Service\DealStockServiceInterface;
use App\Module\Project\Domain\Repository\ProjectRepositoryInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\CustomField\Domain\Exception\CustomFieldValidationException;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\Event\AutomationEvent;
use App\Shared\Event\AutomationEventContext;
use App\Shared\Event\BusinessEvent;
use App\Shared\Event\DealEvent;
use Cycle\Database\DatabaseInterface;
use DateTimeImmutable;
use Exception;
use Psr\EventDispatcher\EventDispatcherInterface;

use function array_diff;
use function array_filter;
use function array_key_exists;
use function array_keys;
use function array_unique;
use function array_values;
use function in_array;
use function implode;
use function is_array;
use function is_bool;
use function is_int;
use function is_string;
use function mb_strlen;
use function preg_match;
use function strtoupper;
use function trim;

final class DealService implements DealServiceInterface
{
    private const ENTITY_TYPE = 'deal';

    public function __construct(
        private readonly DealRepositoryInterface $deals,
        private readonly DealStageRepositoryInterface $stages,
        private readonly DealPipelineRepositoryInterface $pipelines,
        private readonly DealTypeRepositoryInterface $types,
        private readonly DealTagRepositoryInterface $tags,
        private readonly DealTagLinkRepositoryInterface $tagLinks,
        private readonly CurrencyRepositoryInterface $currencies,
        private readonly UserRepositoryInterface $users,
        private readonly CounterpartyRepositoryInterface $counterparties,
        private readonly ProjectRepositoryInterface $projects,
        private readonly ContractRepositoryInterface $contracts,
        private readonly AuditServiceInterface $auditService,
        private readonly EventDispatcherInterface $eventDispatcher,
        private readonly DealCurrencyConverterInterface $currencyConverter,
        private readonly DealCustomFieldServiceInterface $customFields,
        private readonly DatabaseInterface $database,
        private readonly ?DealStockServiceInterface $dealStockService = null,
    ) {
    }

    public function create(array $data, ?int $actorId = null): Deal
    {
        $title = trim($data['title'] ?? '');
        if ($title === '') {
            throw DealValidationException::invalid('Deal title must not be empty.');
        }

        $pipelineId = $data['pipelineId'] ?? 0;
        $this->requirePipeline($pipelineId);

        $stageId = $data['stageId'] ?? null;
        $stage = $stageId === null
            ? $this->firstStage($pipelineId)
            : $this->requireStageInPipeline($stageId, $pipelineId);

        $amount = $data['amount'] ?? 0;
        if ($amount < 0) {
            throw DealValidationException::negativeAmount($amount);
        }

        $currency = $this->resolveCurrency(
            array_key_exists('currency', $data) ? $data['currency'] : null,
        );

        $typeId = $this->nullableId($data['typeId'] ?? null);
        $this->assertType($typeId);

        $tagIds = $this->normalizeTagIds($data['tags'] ?? []);
        $this->assertTags($tagIds);

        $responsibleId = $this->nullableId($data['responsibleId'] ?? null);
        $counterpartyId = $this->nullableId($data['counterpartyId'] ?? null);
        $projectId = $this->nullableId($data['projectId'] ?? null);
        $contractId = $this->nullableId($data['contractId'] ?? null);
        $legalEntityId = $this->nullableId($data['legalEntityId'] ?? null);
        $contactId = $this->nullableId($data['contactId'] ?? null);
        $warehouseId = $this->nullableId($data['warehouseId'] ?? null);
        $this->dealStockService?->assertWarehouseExists($warehouseId);
        $this->assertLinks($responsibleId, $counterpartyId, $projectId, $contractId);

        $externalId = $this->normalizeExternalId($data['externalId'] ?? null);
        if ($externalId !== null && $this->deals->existsByExternalId($externalId)) {
            throw DealValidationException::duplicateExternalId($externalId);
        }

        $dueDate = $this->parseDate($data['dueDate'] ?? null);
        $status = $stage->getGroup()->toDealStatus();

        $customFieldValues = $this->customFields->validateForCreate(
            $this->customFieldInput($data['customFields'] ?? null),
        );

        $deal = new Deal(
            title: $title,
            pipelineId: $pipelineId,
            stageId: (int) $stage->getId(),
            amount: $amount,
            currency: $currency,
            description: $this->nullableString($data['description'] ?? null),
            typeId: $typeId,
            counterpartyId: $counterpartyId,
            responsibleId: $responsibleId,
            projectId: $projectId,
            contractId: $contractId,
            legalEntityId: $legalEntityId,
            contactId: $contactId,
            dueDate: $dueDate,
            externalId: $externalId,
            status: $status,
            warehouseId: $warehouseId,
        );

        if ($status->isClosed()) {
            $deal->changeClosedAt(new DateTimeImmutable());
        }

        $this->database->transaction(function () use ($deal, $tagIds, $customFieldValues): void {
            $this->deals->save($deal);
            $dealId = $deal->getId();

            if ($dealId !== null && $tagIds !== []) {
                $this->tagLinks->replaceForDeal($dealId, $tagIds);
            }
            if ($dealId !== null && $customFieldValues !== []) {
                $this->customFields->saveValuesForDeal($dealId, $customFieldValues);
            }
            if ($deal->getStatus() === DealStatus::Won) {
                $this->dealStockService?->writeOff($deal);
                $this->deals->save($deal);
            }
        });

        $this->auditService->log(self::ENTITY_TYPE, (string) $deal->getId(), AuditAction::Create, $actorId);
        $this->dispatchDealEvent(DealEvent::CREATED, $deal, 'manual');

        if ($status === DealStatus::Won) {
            $this->dispatchDealEvent(DealEvent::WON, $deal, 'manual');
        } elseif ($status === DealStatus::Lost) {
            $this->dispatchDealEvent(DealEvent::LOST, $deal, 'manual');
        }

        $this->publishAutomationChanges($deal, [], $this->snapshot($deal), $actorId, true);

        return $deal;
    }

    public function update(int $id, array $data, ?int $actorId = null): Deal
    {
        $deal = $this->requireDeal($id);
        $before = $this->snapshot($deal);
        $previousStatus = $deal->getStatus();
        $previousStageId = $deal->getStageId();

        $targetStage = null;
        $pipelineChanged = false;

        $pipelineId = $deal->getPipelineId();
        if (array_key_exists('pipelineId', $data)) {
            $pipelineId = (int) $data['pipelineId'];
            $this->requirePipeline($pipelineId);
            $pipelineChanged = $pipelineId !== $deal->getPipelineId();
        }

        if (array_key_exists('stageId', $data)) {
            if ($data['stageId'] === null) {
                throw DealValidationException::invalid('Deal stage cannot be cleared.');
            }

            $stageId = (int) $data['stageId'];
            if ($stageId !== $deal->getStageId() || $pipelineChanged) {
                $targetStage = $this->requireStageInPipeline($stageId, $pipelineId);
            }
        } elseif ($pipelineChanged) {
            $targetStage = $this->firstStage($pipelineId);
        }

        if ($pipelineChanged && $targetStage === null) {
            $targetStage = $this->firstStage($pipelineId);
        }

        if (array_key_exists('title', $data)) {
            $title = trim((string) $data['title']);
            if ($title === '') {
                throw DealValidationException::invalid('Deal title must not be empty.');
            }
            $deal->changeTitle($title);
        }
        if (array_key_exists('description', $data)) {
            $deal->changeDescription($this->nullableString($data['description']));
        }
        if (array_key_exists('amount', $data)) {
            $amount = (int) $data['amount'];
            if ($amount < 0) {
                throw DealValidationException::negativeAmount($amount);
            }
            $deal->changeAmount($amount);
        }
        if (array_key_exists('currency', $data)) {
            $deal->changeCurrency($this->resolveCurrency((string) $data['currency']));
        }
        if (array_key_exists('typeId', $data)) {
            $typeId = $this->nullableId($data['typeId']);
            $this->assertType($typeId);
            $deal->changeType($typeId);
        }
        if (array_key_exists('counterpartyId', $data)) {
            $deal->linkCounterparty($this->nullableId($data['counterpartyId']));
        }
        if (array_key_exists('responsibleId', $data)) {
            $deal->changeResponsible($this->nullableId($data['responsibleId']));
        }
        if (array_key_exists('projectId', $data)) {
            $deal->changeProject($this->nullableId($data['projectId']));
        }
        if (array_key_exists('contractId', $data)) {
            $deal->linkContract($this->nullableId($data['contractId']));
        }
        if (array_key_exists('legalEntityId', $data)) {
            $deal->changeLegalEntity($this->nullableId($data['legalEntityId']));
        }
        if (array_key_exists('contactId', $data)) {
            $deal->linkContact($this->nullableId($data['contactId']));
        }
        if (array_key_exists('warehouseId', $data)) {
            $warehouseId = $this->nullableId($data['warehouseId']);
            if ($deal->getStockWrittenOffAt() !== null && $warehouseId !== $deal->getWarehouseId()) {
                throw DealValidationException::invalid('Cannot change deal warehouse after stock write-off.');
            }
            $this->dealStockService?->assertWarehouseExists($warehouseId);
            $deal->changeWarehouse($warehouseId);
        }
        if (array_key_exists('dueDate', $data)) {
            $deal->changeDueDate($this->parseDate($data['dueDate']));
        }
        if (array_key_exists('externalId', $data)) {
            $externalId = $this->normalizeExternalId($data['externalId']);
            if ($externalId !== null && $this->deals->existsByExternalId($externalId, $id)) {
                throw DealValidationException::duplicateExternalId($externalId);
            }
            $deal->changeExternalId($externalId);
        }
        if (array_key_exists('automationPaused', $data)) {
            if (!is_bool($data['automationPaused'])) {
                throw DealValidationException::invalid('automationPaused must be a boolean.');
            }

            if ($data['automationPaused']) {
                $deal->pauseAutomation();
            } else {
                $deal->resumeAutomation();
            }
        }

        $this->assertLinks(
            $deal->getResponsibleId(),
            $deal->getCounterpartyId(),
            $deal->getProjectId(),
            $deal->getContractId(),
        );

        $tagIds = null;
        if (array_key_exists('tags', $data)) {
            $tagIds = $this->normalizeTagIds($data['tags']);
            $this->assertTags($tagIds);
        }

        $customFieldValues = null;
        if (array_key_exists('customFields', $data)) {
            $customFieldValues = $this->customFields->validateForUpdate(
                $this->customFieldInput($data['customFields']),
            );
        }

        $stageChanged = false;
        if ($targetStage !== null) {
            $deal->changeStage($targetStage);
            $this->applyStageStatus($deal, $targetStage);
            $stageChanged = $targetStage->getId() !== $previousStageId;
        }

        $this->database->transaction(function () use ($deal, $tagIds, $customFieldValues, $stageChanged, $previousStatus): void {
            if ($stageChanged) {
                $this->applyStockTransition($deal, $previousStatus);
            }
            $this->deals->save($deal);

            $dealId = $deal->getId();
            if ($tagIds !== null && $dealId !== null) {
                $this->tagLinks->replaceForDeal($dealId, $tagIds);
            }
            if ($customFieldValues !== null && $dealId !== null && $customFieldValues !== []) {
                $this->customFields->saveValuesForDeal($dealId, $customFieldValues);
            }
        });

        $changes = $this->auditService->diff($before, $this->snapshot($deal));
        if ($changes !== []) {
            $this->auditService->log(self::ENTITY_TYPE, (string) $id, AuditAction::Update, $actorId, $changes);
        }

        if ($stageChanged) {
            $this->auditStageChange($deal, $previousStageId, 'manual', $actorId);
            $this->dispatchStageEvents($deal, $previousStageId, $previousStatus, 'manual');
        }

        if ($changes !== [] || $stageChanged) {
            $this->dispatchDealEvent(DealEvent::UPDATED, $deal, 'manual', [
                'fields' => implode(',', array_keys($changes)),
            ]);
        }

        $this->publishAutomationChanges($deal, $before, $this->snapshot($deal), $actorId);

        return $deal;
    }

    public function setCustomField(int $id, string $code, mixed $value, ?int $actorId = null): Deal
    {
        $deal = $this->requireDeal($id);
        $before = $this->snapshot($deal);

        $this->customFields->setValue($id, $code, $value, $actorId);

        $after = $this->snapshot($deal);
        if ($before !== $after) {
            $this->publishAutomationChanges($deal, $before, $after, $actorId);
        }

        return $deal;
    }

    public function moveToStage(int $id, int $stageId, string $reason = 'manual', ?int $actorId = null): Deal
    {
        $result = $this->database->transaction(function () use ($id, $stageId): array {
            $deal = $this->deals->findByIdForUpdate($id) ?? throw DealNotFoundException::forId($id);
            $stage = $this->stages->findById($stageId) ?? throw DealValidationException::invalid(
                "Deal stage {$stageId} not found.",
            );

            if ($stage->getPipelineId() !== $deal->getPipelineId()) {
                throw DealValidationException::stageNotInPipeline($stageId, $deal->getPipelineId());
            }

            if ($deal->getStageId() === $stageId) {
                return [$deal, null, $deal->getStatus()];
            }

            $previousStageId = $deal->getStageId();
            $previousStatus = $deal->getStatus();

            $deal->changeStage($stage);
            $this->applyStageStatus($deal, $stage);
            $this->applyStockTransition($deal, $previousStatus);
            $this->deals->save($deal);

            return [$deal, $previousStageId, $previousStatus];
        });

        /** @var Deal $deal */
        $deal = $result[0];
        /** @var int|null $previousStageId */
        $previousStageId = $result[1];
        /** @var DealStatus $previousStatus */
        $previousStatus = $result[2];

        if ($previousStageId !== null) {
            $this->auditStageChange($deal, $previousStageId, $reason, $actorId);
            $this->dispatchStageEvents($deal, $previousStageId, $previousStatus, $reason);
            $this->dispatchDealEvent(DealEvent::UPDATED, $deal, $reason);

            $after = $this->snapshot($deal);
            $before = $after;
            $before['stageId'] = $previousStageId;
            $before['status'] = $previousStatus->value;
            $this->publishAutomationChanges($deal, $before, $after, $actorId);
        }

        return $deal;
    }

    public function moveToPipeline(int $id, int $pipelineId, ?int $stageId = null, ?int $actorId = null): Deal
    {
        $result = $this->database->transaction(function () use ($id, $pipelineId, $stageId): array {
            $deal = $this->deals->findByIdForUpdate($id) ?? throw DealNotFoundException::forId($id);
            $this->requirePipeline($pipelineId);

            $stage = $stageId === null
                ? $this->firstStage($pipelineId)
                : $this->requireStageInPipeline($stageId, $pipelineId);

            $previousStageId = $deal->getStageId();
            $previousStatus = $deal->getStatus();

            if ($previousStageId === (int) $stage->getId() && $deal->getPipelineId() === $pipelineId) {
                return [$deal, null, $previousStatus, $previousStageId];
            }

            $deal->changePipeline($pipelineId);
            $deal->changeStage($stage);
            $this->applyStageStatus($deal, $stage);
            $this->applyStockTransition($deal, $previousStatus);
            $this->deals->save($deal);

            return [$deal, $previousStageId, $previousStatus, $previousStageId];
        });

        /** @var Deal $deal */
        $deal = $result[0];
        /** @var int|null $previousStageId */
        $previousStageId = $result[1];
        /** @var DealStatus $previousStatus */
        $previousStatus = $result[2];

        if ($previousStageId !== null) {
            $this->auditStageChange($deal, $previousStageId, 'manual', $actorId);
            $this->dispatchStageEvents($deal, $previousStageId, $previousStatus, 'manual');
            $this->dispatchDealEvent(DealEvent::UPDATED, $deal, 'manual');

            $after = $this->snapshot($deal);
            $before = $after;
            $before['stageId'] = $previousStageId;
            $before['status'] = $previousStatus->value;
            $this->publishAutomationChanges($deal, $before, $after, $actorId);
        }

        return $deal;
    }

    public function delete(int $id, ?int $actorId = null): void
    {
        $deal = $this->requireDeal($id);
        if ($deal->getStockWrittenOffAt() !== null && $this->dealStockService !== null) {
            $this->database->transaction(function () use ($deal, $id, $actorId): void {
                $this->dealStockService?->returnStock($deal);
                $this->deals->delete($deal);
                $this->auditService->log(self::ENTITY_TYPE, (string) $id, AuditAction::Delete, $actorId);
            });
            return;
        }
        $this->deals->delete($deal);
        $this->auditService->log(self::ENTITY_TYPE, (string) $id, AuditAction::Delete, $actorId);
    }

    public function restore(int $id, ?int $actorId = null): Deal
    {
        $deal = $this->deals->findWithDeleted($id) ?? throw DealNotFoundException::forId($id);

        if (!$deal->isDeleted()) {
            return $deal;
        }

        $deal->restore();
        $stage = $this->stages->findById($deal->getStageId());
        if ($stage !== null) {
            $this->applyStageStatus($deal, $stage);
        }

        $this->deals->save($deal);
        $this->auditService->log(self::ENTITY_TYPE, (string) $id, AuditAction::Restore, $actorId);

        return $deal;
    }

    public function findById(int $id): Deal
    {
        return $this->requireDeal($id);
    }

    public function findAll(array $filters = [], bool $includeDeleted = false): array
    {
        return $this->deals->findAll($filters, $includeDeleted);
    }

    public function findPage(
        PaginationParams $params,
        ?int $pipelineId = null,
        ?int $stageId = null,
        ?int $typeId = null,
        ?int $tagId = null,
        ?int $responsibleId = null,
        ?int $counterpartyId = null,
        ?DealStatus $status = null,
        ?string $search = null,
        bool $includeDeleted = false,
        ?int $legalEntityId = null,
        ?DateTimeImmutable $updatedFrom = null,
        ?int $contactId = null,
    ): PaginatedResult {
        return $this->deals->findPage(
            $params,
            $pipelineId,
            $stageId,
            $typeId,
            $tagId,
            $responsibleId,
            $counterpartyId,
            $status,
            $search,
            $includeDeleted,
            $legalEntityId,
            $updatedFrom,
            $contactId,
        );
    }

    public function findByPipeline(
        int $pipelineId,
        ?int $legalEntityId = null,
        ?int $responsibleId = null,
        ?DateTimeImmutable $updatedFrom = null,
    ): array {
        return $this->deals->findByPipeline(
            $pipelineId,
            false,
            $legalEntityId,
            $responsibleId,
            $updatedFrom,
        );
    }

    private function applyStockTransition(Deal $deal, DealStatus $previousStatus): void
    {
        if ($this->dealStockService === null) {
            return;
        }
        $newStatus = $deal->getStatus();
        if ($previousStatus !== DealStatus::Won && $newStatus === DealStatus::Won) {
            $this->dealStockService->writeOff($deal);
        } elseif ($previousStatus === DealStatus::Won && $newStatus !== DealStatus::Won) {
            $this->dealStockService->returnStock($deal);
        }
    }

    private function requireDeal(int $id): Deal
    {
        return $this->deals->findById($id) ?? throw DealNotFoundException::forId($id);
    }

    private function requirePipeline(int $pipelineId): void
    {
        if ($pipelineId < 1 || $this->pipelines->findById($pipelineId) === null) {
            throw DealValidationException::invalid("Deal pipeline {$pipelineId} not found.");
        }
    }

    private function requireStageInPipeline(int $stageId, int $pipelineId): DealStage
    {
        $stage = $this->stages->findById($stageId);
        if ($stage === null) {
            throw DealValidationException::invalid("Deal stage {$stageId} not found.");
        }
        if ($stage->getPipelineId() !== $pipelineId) {
            throw DealValidationException::stageNotInPipeline($stageId, $pipelineId);
        }

        return $stage;
    }

    private function firstStage(int $pipelineId): DealStage
    {
        $stages = $this->stages->findByPipeline($pipelineId);
        if ($stages === []) {
            throw DealValidationException::invalid("Deal pipeline {$pipelineId} has no stages.");
        }

        return $stages[0];
    }

    private function resolveCurrency(?string $currency): string
    {
        $code = $currency === null || trim($currency) === ''
            ? $this->currencyConverter->getDefaultCurrency()
            : $currency;
        $code = strtoupper(trim($code));

        if (preg_match('/^[A-Z]{3}$/', $code) !== 1) {
            throw DealValidationException::unknownCurrency($code);
        }

        $found = $this->currencies->findByCode($code);
        if ($found === null || !$found->isActive()) {
            throw DealValidationException::unknownCurrency($code);
        }

        return $code;
    }

    private function assertType(?int $typeId): void
    {
        if ($typeId === null) {
            return;
        }

        $type = $this->types->findById($typeId);
        if ($type === null || !$type->isActive()) {
            throw DealValidationException::inactiveType($typeId);
        }
    }

    /**
     * @param list<int> $tagIds
     */
    private function assertTags(array $tagIds): void
    {
        foreach ($tagIds as $tagId) {
            if ($this->tags->findById($tagId) === null) {
                throw DealValidationException::invalid("Deal tag {$tagId} not found.");
            }
        }
    }

    private function assertLinks(
        ?int $responsibleId,
        ?int $counterpartyId,
        ?int $projectId,
        ?int $contractId,
    ): void {
        if ($responsibleId !== null && $this->users->findById($responsibleId) === null) {
            throw DealValidationException::invalid("User {$responsibleId} not found.");
        }
        if ($counterpartyId !== null && $this->counterparties->findById($counterpartyId) === null) {
            throw DealValidationException::invalid("Counterparty {$counterpartyId} not found.");
        }
        if ($projectId !== null && $this->projects->findById($projectId) === null) {
            throw DealValidationException::invalid("Project {$projectId} not found.");
        }
        if ($contractId !== null && $this->contracts->findById($contractId) === null) {
            throw DealValidationException::invalid("Contract {$contractId} not found.");
        }
    }

    private function applyStageStatus(Deal $deal, DealStage $stage): void
    {
        $status = $stage->getGroup()->toDealStatus();
        $deal->changeStatus($status);

        if ($status->isClosed()) {
            if ($deal->getClosedAt() === null) {
                $deal->changeClosedAt(new DateTimeImmutable());
            }
        } elseif ($deal->getClosedAt() !== null) {
            $deal->changeClosedAt(null);
        }
    }

    private function nullableId(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        $id = (int) $value;
        if ($id < 1) {
            throw DealValidationException::invalid('Identifier must be a positive integer.');
        }

        return $id;
    }

    private function nullableString(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }

    private function normalizeExternalId(mixed $value): ?string
    {
        $externalId = $this->nullableString($value);
        if ($externalId !== null && mb_strlen($externalId) > 64) {
            throw DealValidationException::invalid('Deal external id must not exceed 64 characters.');
        }

        return $externalId;
    }

    private function parseDate(mixed $value): ?DateTimeImmutable
    {
        if ($value === null || $value === '') {
            return null;
        }
        if ($value instanceof DateTimeImmutable) {
            return $value;
        }

        try {
            return new DateTimeImmutable((string) $value);
        } catch (Exception) {
            throw DealValidationException::invalid('Deal due date is invalid.');
        }
    }

    /**
     * @return list<int>
     */
    private function normalizeTagIds(mixed $value): array
    {
        if ($value === null) {
            return [];
        }
        if (!is_array($value)) {
            throw DealValidationException::invalid('Deal tags must be an array of ids.');
        }

        $ids = [];
        foreach ($value as $tagId) {
            if (!is_int($tagId) || $tagId < 1) {
                throw DealValidationException::invalid('Deal tag id must be a positive integer.');
            }
            $ids[] = $tagId;
        }

        /** @var list<int> $unique */
        $unique = array_values(array_unique($ids));

        return $unique;
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(Deal $deal): array
    {
        $id = $deal->getId();

        $result = [
            'title' => $deal->getTitle(),
            'description' => $deal->getDescription(),
            'amount' => $deal->getAmount(),
            'currency' => $deal->getCurrency(),
            'pipelineId' => $deal->getPipelineId(),
            'stageId' => $deal->getStageId(),
            'status' => $deal->getStatus()->value,
            'closedAt' => $deal->getClosedAt()?->format('Y-m-d H:i:s'),
            'typeId' => $deal->getTypeId(),
            'counterpartyId' => $deal->getCounterpartyId(),
            'responsibleId' => $deal->getResponsibleId(),
            'projectId' => $deal->getProjectId(),
            'contractId' => $deal->getContractId(),
            'contactId' => $deal->getContactId(),
            'legalEntityId' => $deal->getLegalEntityId(),
            'externalId' => $deal->getExternalId(),
            'automationPaused' => $deal->isAutomationPaused(),
            'dueDate' => $deal->getDueDate()?->format('Y-m-d'),
            'tags' => $id === null ? [] : $this->tagLinks->findTagIdsByDeal($id),
        ];

        if ($id !== null) {
            foreach ($this->customFields->valuesForDeal($id) as $code => $value) {
                $result['custom.' . $code] = $value;
            }
        }

        return $result;
    }

    /**
     * @return array<string, mixed>
     */
    private function customFieldInput(mixed $value): array
    {
        if ($value === null) {
            return [];
        }
        if (!is_array($value)) {
            throw CustomFieldValidationException::forPath(
                'customFields',
                'customFields must be an object keyed by custom field code.',
            );
        }

        /** @var array<string, mixed> $value */
        return $value;
    }

    private function auditStageChange(Deal $deal, int $previousStageId, string $reason, ?int $actorId): void
    {
        $this->auditService->log(
            self::ENTITY_TYPE,
            (string) $deal->getId(),
            AuditAction::Update,
            $actorId,
            [
                'event' => 'deal.stage_changed',
                'reason' => $reason,
                'stageId' => ['old' => $previousStageId, 'new' => $deal->getStageId()],
                'status' => ['new' => $deal->getStatus()->value],
                'closedAt' => $deal->getClosedAt()?->format('Y-m-d H:i:s'),
            ],
        );
    }

    /**
     * @param array<string, scalar|null> $extra
     */
    private function dispatchDealEvent(string $name, Deal $deal, ?string $reason, array $extra = []): void
    {
        $context = [
            'dealId' => $deal->getId(),
            'title' => $deal->getTitle(),
            'pipelineId' => $deal->getPipelineId(),
            'stageId' => $deal->getStageId(),
            'status' => $deal->getStatus()->value,
            'amount' => $deal->getAmount(),
            'currency' => $deal->getCurrency(),
            'reason' => $reason,
        ];

        foreach ($extra as $key => $value) {
            $context[$key] = $value;
        }

        $changedAt = $deal->getUpdatedAt()?->format('YmdHis') ?? 'new';

        $this->eventDispatcher->dispatch(new BusinessEvent(
            $name,
            $context,
            'deal:' . (string) $deal->getId() . ':' . $name . ':' . $changedAt,
        ));
    }

    /**
     * Публикация доменных событий автоматизации (additive к BusinessEvent).
     *
     * @param array<string, mixed> $before
     * @param array<string, mixed> $after
     */
    private function publishAutomationChanges(
        Deal $deal,
        array $before,
        array $after,
        ?int $actorId,
        bool $created = false,
    ): void {
        $id = $deal->getId();
        if ($id === null) {
            return;
        }

        $legalEntityId = isset($after['legalEntityId']) ? (int) $after['legalEntityId'] : null;
        $publish = function (string $event) use ($id, $before, $after, $legalEntityId): void {
            $this->eventDispatcher->dispatch(new AutomationEvent(
                entity: 'deal',
                event: $event,
                entityId: $id,
                legalEntityId: $legalEntityId,
                before: $before,
                after: $after,
                eventVersion: AutomationEvent::nextVersion(),
                occurredAt: new DateTimeImmutable(),
                causationChain: AutomationEventContext::chain(),
            ));
        };

        if ($created) {
            $publish('deal.created');
            if (($after['status'] ?? null) === DealStatus::Won->value) {
                $publish('deal.closed_won');
            } elseif (($after['status'] ?? null) === DealStatus::Lost->value) {
                $publish('deal.closed_lost');
            }

            return;
        }

        $changed = array_keys(array_filter(
            $after,
            static fn(mixed $value, string $key): bool => ($before[$key] ?? null) !== $value,
            ARRAY_FILTER_USE_BOTH,
        ));

        if (in_array('stageId', $changed, true)) {
            $publish('deal.stage_changed');
        }
        if (in_array('amount', $changed, true)) {
            $publish('deal.amount_changed');
        }
        if (in_array('responsibleId', $changed, true)) {
            $publish('deal.responsible_changed');
        }

        $fieldChanges = array_values(array_diff($changed, [
            'stageId', 'amount', 'responsibleId', 'status', 'closedAt', 'updatedAt',
        ]));
        if ($fieldChanges !== []) {
            $publish('deal.field_changed');
        }

        $previousStatus = (string) ($before['status'] ?? '');
        $currentStatus = (string) ($after['status'] ?? '');
        if ($previousStatus !== $currentStatus) {
            if ($currentStatus === DealStatus::Won->value) {
                $publish('deal.closed_won');
            } elseif ($currentStatus === DealStatus::Lost->value) {
                $publish('deal.closed_lost');
            }
        }
    }

    private function dispatchStageEvents(
        Deal $deal,
        int $previousStageId,
        DealStatus $previousStatus,
        string $reason,
    ): void {
        $this->dispatchDealEvent(DealEvent::STAGE_CHANGED, $deal, $reason, [
            'previousStageId' => $previousStageId,
            'previousStatus' => $previousStatus->value,
        ]);

        $status = $deal->getStatus();
        if ($status === $previousStatus) {
            return;
        }

        if ($status === DealStatus::Won) {
            $this->dispatchDealEvent(DealEvent::WON, $deal, $reason);
        } elseif ($status === DealStatus::Lost) {
            $this->dispatchDealEvent(DealEvent::LOST, $deal, $reason);
        } elseif ($previousStatus->isClosed()) {
            $this->dispatchDealEvent(DealEvent::REOPENED, $deal, $reason);
        }
    }

}
