<?php

declare(strict_types=1);

namespace App\Module\Deal\Domain\Repository;

use App\Module\Deal\Domain\Entity\Deal;
use App\Module\Deal\Domain\Enum\DealStatus;
use App\Module\Deal\Domain\ValueObject\DealStageTotals;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use DateTimeImmutable;

interface DealRepositoryInterface
{
    public function findById(int $id): ?Deal;

    /**
     * Блокировка строки `SELECT ... FOR UPDATE`; вызывать внутри транзакции
     * при смене стадии/массовых операциях.
     */
    public function findByIdForUpdate(int $id): ?Deal;

    public function findWithDeleted(int $id): ?Deal;

    public function findByExternalId(string $externalId): ?Deal;

    /**
     * Фильтрованный список в стабильном порядке (stage sort order, id).
     *
     * @param array{
     *     pipelineId?: int,
     *     stageId?: int,
     *     typeId?: int,
     *     tagId?: int,
     *     responsibleId?: int,
     *     counterpartyId?: int,
     *     contactId?: int,
     *     legalEntityId?: int,
     *     status?: DealStatus,
     *     search?: string,
     *     createdFrom?: DateTimeImmutable,
     *     createdTo?: DateTimeImmutable,
     *     updatedFrom?: DateTimeImmutable
     * } $filters
     *
     * @return list<Deal>
     */
    public function findAll(array $filters = [], bool $includeDeleted = false): array;

    /**
     * Постраничный список с фильтрами `GET /deals`.
     *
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
        ?DateTimeImmutable $updatedFrom = null,
        ?int $contactId = null,
    ): PaginatedResult;

    /**
     * @return list<Deal>
     */
    public function findByPipeline(
        int $pipelineId,
        bool $includeDeleted = false,
        ?int $legalEntityId = null,
        ?int $responsibleId = null,
        ?DateTimeImmutable $updatedFrom = null,
    ): array;

    /**
     * @return list<Deal>
     */
    public function findByStage(int $stageId, bool $includeDeleted = false): array;

    /**
     * Сделки стадии с блокировкой строк `SELECT ... FOR UPDATE`.
     *
     * Вызывать внутри транзакции при смене группы стадии: пересчёт статусов
     * должен видеть согласованный набор сделок.
     *
     * @return list<Deal>
     */
    public function findByStageForUpdate(int $stageId): array;

    /**
     * @return list<Deal>
     */
    public function findByCounterparty(int $counterpartyId): array;

    /**
     * Сделки, привязанные к контакту.
     *
     * @return list<Deal>
     */
    public function findByContactId(int $contactId): array;

    /**
     * Открытые сделки для ежедневного скана автоматизации.
     *
     * @return list<Deal>
     */
    public function findOpenForAutomation(?int $pipelineId = null): array;

    /**
     * Won-сделки ответственного с датой закрытия в периоде [from, to], без удалённых.
     *
     * @return list<Deal>
     */
    public function findWonForResponsibleInPeriod(
        int $responsibleId,
        DateTimeImmutable $from,
        DateTimeImmutable $to,
    ): array;

    public function existsByExternalId(string $externalId, ?int $exceptId = null): bool;

    public function countByPipeline(int $pipelineId): int;

    public function countByStage(int $stageId): int;

    public function countByType(int $typeId): int;

    public function countByTag(int $tagId): int;

    /**
     * Количество сделок по каждой стадии (включая soft-deleted — для
     * защиты используемых стадий от удаления).
     *
     * @param list<int> $stageIds
     *
     * @return array<int, int> ключ — id стадии
     */
    public function countByStages(array $stageIds): array;

    /**
     * Суммы и количество сделок для kanban-колонок, сгруппированные
     * по стадии и валюте. Фильтры должны совпадать с выборкой карточек,
     * иначе счётчики колонок разойдутся с содержимым.
     *
     * @return list<DealStageTotals>
     */
    public function aggregateKanbanTotals(
        int $pipelineId,
        ?int $legalEntityId = null,
        ?int $responsibleId = null,
        ?DateTimeImmutable $updatedFrom = null,
    ): array;

    public function save(Deal $deal): void;

    /** Мягкое удаление: сущность помечается `deleted_at` и сохраняется. */
    public function delete(Deal $deal): void;
}
