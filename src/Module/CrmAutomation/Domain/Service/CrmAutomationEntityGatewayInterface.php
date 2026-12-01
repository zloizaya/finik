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

namespace App\Module\CrmAutomation\Domain\Service;

use App\Module\CrmAutomation\Domain\Enum\CrmAutomationEntity;

/**
 * Порт доступа к сущностям других модулей.
 *
 * Реализация живёт в Infrastructure и импортирует чужие Application-сервисы
 * и Cycle-репозитории. Домен и Application модуля автоматизации не зависят
 * от Domain-сущностей других модулей — только от этого контракта и массивов
 * снимков.
 */
interface CrmAutomationEntityGatewayInterface
{
    /**
     * @return array<array-key, mixed>|null
     */
    public function snapshot(CrmAutomationEntity $entity, int $id): ?array;

    /**
     * Объекты для периодических триггеров.
     *
     * @return list<array{id: int, legalEntityId: int|null, snapshot: array<array-key, mixed>}>
     */
    public function all(CrmAutomationEntity $entity, ?int $legalEntityId = null): array;

    /**
     * Обновить поле сущности и вернуть новый снимок.
     *
     * @return array<array-key, mixed>
     */
    public function updateField(
        CrmAutomationEntity $entity,
        int $id,
        string $field,
        mixed $value,
        ?int $actorId = null,
    ): array;

    /**
     * @return array<array-key, mixed>
     */
    public function changeDealStage(int $dealId, int $stageId, ?int $pipelineId, ?int $actorId = null): array;

    /**
     * @return array<array-key, mixed>
     */
    public function assignResponsible(
        CrmAutomationEntity $entity,
        int $id,
        ?int $userId,
        ?int $actorId = null,
    ): array;

    /**
     * @return array<array-key, mixed>
     */
    public function addComment(
        CrmAutomationEntity $entity,
        int $id,
        string $text,
        ?int $actorId = null,
    ): array;

    /**
     * @param array<array-key, mixed> $fields
     * @return array<array-key, mixed>
     */
    public function updateCounterparty(int $id, array $fields, ?int $actorId = null): array;

    /**
     * @param array<string, mixed> $data
     * @return array<array-key, mixed>
     */
    public function createTask(array $data, ?int $actorId = null): array;

    /**
     * @param array<string, mixed> $data
     * @return array<array-key, mixed>
     */
    public function createInvoice(array $data, ?int $actorId = null): array;

    /**
     * @param array<string, mixed> $data
     * @return array<array-key, mixed>
     */
    public function createPaymentRequest(array $data, ?int $actorId = null): array;

    /**
     * @param array<string, mixed> $data
     * @return array<array-key, mixed>
     */
    public function createScheduledPayment(array $data): array;

    /**
     * @param array<string, mixed> $data
     * @return array<array-key, mixed>
     */
    public function createDocument(array $data, ?int $actorId = null): array;

    /**
     * @param array<string, mixed> $source
     * @return array<array-key, mixed>
     */
    public function attachFile(
        CrmAutomationEntity $entity,
        int $entityId,
        array $source,
        ?int $actorId = null,
    ): array;

    /**
     * @param array<string, mixed> $data
     * @return array<array-key, mixed>
     */
    public function sendNotification(array $data, ?int $actorId = null): array;

    /**
     * @param array<string, mixed> $data
     * @return array<array-key, mixed>
     */
    public function sendEmail(array $data, ?int $actorId = null): array;

    /**
     * @return array{id: int, fullName: string, email: string}|null
     */
    public function findUser(int $id): ?array;

    /**
     * @return list<array{id: int, fullName: string, email: string}>
     */
    public function findUsersByRole(string $role): array;

    /**
     * @return array<array-key, mixed>|null
     */
    public function findCounterparty(int $id): ?array;

    /**
     * @return array{contents: string, fileName: string}|null
     */
    public function renderInvoicePdf(int $invoiceId): ?array;

    /**
     * @return array<array-key, mixed>
     */
    public function createAttachmentFromContents(
        CrmAutomationEntity $entity,
        int $entityId,
        string $fileName,
        string $mimeType,
        string $contents,
        ?int $actorId = null,
    ): array;
}
