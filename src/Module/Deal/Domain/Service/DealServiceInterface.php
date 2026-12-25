<?php

declare(strict_types=1);

namespace App\Module\Deal\Domain\Service;

use App\Module\Deal\Domain\Entity\Deal;
use App\Module\Deal\Domain\Enum\DealStatus;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;

interface DealServiceInterface
{
    /**
     * @param array{
     *     title: string,
     *     pipelineId: int,
     *     stageId?: int|null,
     *     amount?: int,
     *     currency?: string,
     *     description?: string|null,
     *     typeId?: int|null,
     *     counterpartyId?: int|null,
     *     responsibleId?: int|null,
     *     projectId?: int|null,
     *     contractId?: int|null,
     *     legalEntityId?: int|null,
     *     contactId?: int|null,
     *     warehouseId?: int|null,
     *     dueDate?: \DateTimeImmutable|string|null,
     *     externalId?: string|null,
     *     tags?: list<int>,
     *     customFields?: array<string, mixed>
     * } $data
     */
    public function create(array $data, ?int $actorId = null): Deal;

    /**
     * @param array<string, mixed> $data
     */
    public function update(int $id, array $data, ?int $actorId = null): Deal;

    /**
     * Точечная запись пользовательского поля сделки (CRM Automation).
     *
     * Публикует `deal.field_changed`, как и обычное обновление сделки.
     */
    public function setCustomField(int $id, string $code, mixed $value, ?int $actorId = null): Deal;

    /**
     * Смена стадии: статус и `closed_at` пересчитываются сервисом,
     * события — `deal.stage_changed` + `deal.won`/`deal.lost`/`deal.reopened`.
     *
     * @param string $reason manual|payment_received|invoice_overdue
     */
    public function moveToStage(
        int $id,
        int $stageId,
        string $reason = 'manual',
        ?int $actorId = null,
    ): Deal;

    /**
     * Перенос в другую воронку; при `$stageId = null` сервис выбирает
     * первую стадию воронки.
     */
    public function moveToPipeline(
        int $id,
        int $pipelineId,
        ?int $stageId = null,
        ?int $actorId = null,
    ): Deal;

    public function delete(int $id, ?int $actorId = null): void;

    public function restore(int $id, ?int $actorId = null): Deal;

    /**
     * @throws \App\Module\Deal\Domain\Exception\DealNotFoundException
     */
    public function findById(int $id): Deal;

    /**
     * @param array{
     *     pipelineId?: int,
     *     stageId?: int,
     *     typeId?: int,
     *     tagId?: int,
     *     responsibleId?: int,
     *     counterpartyId?: int,
     *     contactId?: int,
     *     status?: DealStatus,
     *     search?: string,
     *     createdFrom?: \DateTimeImmutable,
     *     createdTo?: \DateTimeImmutable,
     *     updatedFrom?: \DateTimeImmutable
     * } $filters
     *
     * @return list<Deal>
     */
    public function findAll(array $filters = [], bool $includeDeleted = false): array;

    /**
     * @return PaginatedResult<Deal>
     */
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
        ?\DateTimeImmutable $updatedFrom = null,
        ?int $contactId = null,
    ): PaginatedResult;

    /**
     * Сделки воронки для kanban в порядке стадий и сортировки.
     *
     * @return list<Deal>
     */
    public function findByPipeline(
        int $pipelineId,
        ?int $legalEntityId = null,
        ?int $responsibleId = null,
        ?\DateTimeImmutable $updatedFrom = null,
    ): array;
}
