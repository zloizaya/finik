<?php

declare(strict_types=1);

namespace App\Module\Deal\Api\Presenter;

use App\Api\Shared\Presenter\PresenterInterface;
use App\Module\Auth\Domain\Entity\User;
use App\Module\Auth\Domain\Repository\UserRepositoryInterface;
use App\Module\Contract\Domain\Entity\Contract;
use App\Module\Contract\Domain\Repository\ContractRepositoryInterface;
use App\Module\Counterparty\Domain\Entity\Counterparty;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\Deal\Domain\Entity\Deal;
use App\Module\Deal\Domain\Entity\DealPipeline;
use App\Module\Deal\Domain\Entity\DealStage;
use App\Module\Deal\Domain\Entity\DealTag;
use App\Module\Deal\Domain\Entity\DealType;
use App\Module\Deal\Domain\Repository\DealPipelineRepositoryInterface;
use App\Module\Deal\Domain\Repository\DealStageRepositoryInterface;
use App\Module\Deal\Domain\Repository\DealTagRepositoryInterface;
use App\Module\Deal\Domain\Repository\DealTypeRepositoryInterface;
use App\Module\Deal\Domain\Service\DealCustomFieldServiceInterface;
use App\Module\Project\Domain\Entity\Project;
use App\Module\Project\Domain\Repository\ProjectRepositoryInterface;

use function array_filter;
use function array_map;
use function implode;
use function trim;

/**
 * @implements PresenterInterface<Deal>
 */
final readonly class DealPresenter implements PresenterInterface
{
    public function __construct(
        private DealPipelineRepositoryInterface $pipelines,
        private DealStageRepositoryInterface $stages,
        private DealTypeRepositoryInterface $types,
        private DealTagRepositoryInterface $tags,
        private CounterpartyRepositoryInterface $counterparties,
        private UserRepositoryInterface $users,
        private ProjectRepositoryInterface $projects,
        private ContractRepositoryInterface $contracts,
        private DealCustomFieldServiceInterface $customFields,
        private DealPipelinePresenter $pipelinePresenter,
    ) {}

    public function present(mixed $value): array
    {
        if (!$value instanceof Deal) {
            return [];
        }

        $pipeline = $this->pipelines->findById($value->getPipelineId());
        $stage = $this->stages->findById($value->getStageId());
        $typeId = $value->getTypeId();
        $type = $typeId === null ? null : $this->types->findById($typeId);
        $dealId = (int) $value->getId();

        return [
            'id' => $value->getId(),
            'externalId' => $value->getExternalId(),
            'title' => $value->getTitle(),
            'description' => $value->getDescription(),
            'amount' => $value->getAmount(),
            'currency' => $value->getCurrency(),
            'pipelineId' => $value->getPipelineId(),
            'stageId' => $value->getStageId(),
            'typeId' => $value->getTypeId(),
            'counterpartyId' => $value->getCounterpartyId(),
            'responsibleId' => $value->getResponsibleId(),
            'projectId' => $value->getProjectId(),
            'contractId' => $value->getContractId(),
            'contactId' => $value->getContactId(),
            'legalEntityId' => $value->getLegalEntityId(),
            'warehouseId' => $value->getWarehouseId(),
            'stockWrittenOffAt' => $value->getStockWrittenOffAt()?->format(DATE_ATOM),
            'status' => $value->getStatus()->value,
            'closedAt' => $value->getClosedAt()?->format(DATE_ATOM),
            'automationPaused' => $value->isAutomationPaused(),
            'dueDate' => $value->getDueDate()?->format('Y-m-d'),
            'createdAt' => $value->getCreatedAt()->format(DATE_ATOM),
            'updatedAt' => $value->getUpdatedAt()?->format(DATE_ATOM),
            'deletedAt' => $value->getDeletedAt()?->format(DATE_ATOM),
            'pipeline' => $pipeline === null ? null : $this->presentPipelineSummary($pipeline),
            'stage' => $stage === null ? null : $this->presentStage($stage),
            'type' => $type === null ? null : $this->presentType($type),
            'tags' => $dealId > 0 ? $this->presentTags($dealId) : [],
            'counterparty' => $this->presentCounterparty($value->getCounterpartyId()),
            'responsible' => $this->presentResponsible($value->getResponsibleId()),
            'project' => $this->presentProject($value->getProjectId()),
            'contract' => $this->presentContract($value->getContractId()),
        ];
    }

    /**
     * Детальная карточка: воронка со стадиями, autoWon/autoLost.
     */
    public function presentDetail(Deal $deal): array
    {
        $data = $this->present($deal);
        $pipeline = $this->pipelines->findById($deal->getPipelineId());
        $data['pipeline'] = $pipeline === null ? null : $this->pipelinePresenter->present($pipeline);

        $dealId = $deal->getId();
        $data['customFields'] = $dealId === null ? [] : $this->customFields->valuesForDeal($dealId);

        return $data;
    }

    private function presentPipelineSummary(DealPipeline $pipeline): array
    {
        return [
            'id' => $pipeline->getId(),
            'name' => $pipeline->getName(),
            'isDefault' => $pipeline->isDefault(),
            'sortOrder' => $pipeline->getSortOrder(),
            'autoWonStageId' => $pipeline->getAutoWonStageId(),
            'autoLostStageId' => $pipeline->getAutoLostStageId(),
        ];
    }

    private function presentStage(DealStage $stage): array
    {
        return [
            'id' => $stage->getId(),
            'pipelineId' => $stage->getPipelineId(),
            'name' => $stage->getName(),
            'sortOrder' => $stage->getSortOrder(),
            'color' => $stage->getColor(),
            'group' => $stage->getGroup()->value,
        ];
    }

    private function presentType(DealType $type): array
    {
        return [
            'id' => $type->getId(),
            'name' => $type->getName(),
            'color' => $type->getColor(),
            'isActive' => $type->isActive(),
        ];
    }

    /**
     * @return list<array{id: int|null, name: string, color: string|null}>
     */
    private function presentTags(int $dealId): array
    {
        return array_map(
            static fn(DealTag $tag): array => [
                'id' => $tag->getId(),
                'name' => $tag->getName(),
                'color' => $tag->getColor(),
            ],
            $this->tags->findTagsByDeal($dealId),
        );
    }

    private function presentCounterparty(?int $id): ?array
    {
        if ($id === null) {
            return null;
        }

        $counterparty = $this->counterparties->findById($id);
        if (!$counterparty instanceof Counterparty) {
            return null;
        }

        return [
            'id' => $counterparty->getId(),
            'name' => $counterparty->getName(),
            'phone' => $counterparty->getPhone(),
            'email' => $counterparty->getEmail(),
        ];
    }

    private function presentResponsible(?int $id): ?array
    {
        if ($id === null) {
            return null;
        }

        $user = $this->users->findById($id);
        if (!$user instanceof User) {
            return null;
        }

        return [
            'id' => $user->getId(),
            'name' => $this->userName($user),
        ];
    }

    private function presentProject(?int $id): ?array
    {
        if ($id === null) {
            return null;
        }

        $project = $this->projects->findById($id);
        if (!$project instanceof Project) {
            return null;
        }

        return [
            'id' => $project->getId(),
            'name' => $project->getName(),
            'code' => $project->getCode(),
        ];
    }

    private function presentContract(?int $id): ?array
    {
        if ($id === null) {
            return null;
        }

        $contract = $this->contracts->findById($id);
        if (!$contract instanceof Contract) {
            return null;
        }

        return [
            'id' => $contract->getId(),
            'number' => $contract->getNumber(),
            'signedAt' => $contract->getSignedAt()->format('Y-m-d'),
            'amount' => $contract->getAmount(),
            'currency' => $contract->getCurrency(),
            'subject' => $contract->getSubject(),
            'status' => $contract->getStatus(),
        ];
    }

    private function userName(User $user): string
    {
        $parts = array_filter([
            $user->getLastName(),
            $user->getFirstName(),
            $user->getMiddleName(),
        ], static fn(?string $part): bool => $part !== null && trim($part) !== '');

        $name = trim(implode(' ', $parts));

        return $name === '' ? $user->getEmail() : $name;
    }
}
