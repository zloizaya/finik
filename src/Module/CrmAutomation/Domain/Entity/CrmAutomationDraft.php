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

namespace App\Module\CrmAutomation\Domain\Entity;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use DateTimeImmutable;

/**
 * Черновик незавершённого правила в визуальном конструкторе.
 *
 * У пользователя один актуальный черновик (уникальный `user_id`);
 * `payload` — произвольный JSON правила, `updated_at` обновляется при
 * каждом сохранении. TTL 30 дней чистит `crm-automation:purge`.
 */
#[Entity(table: 'crm_automation_draft')]
class CrmAutomationDraft
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'integer')]
    private int $userId;

    #[Column(type: 'integer', nullable: true)]
    private ?int $legalEntityId = null;

    /** @var array<array-key, mixed> */
    #[Column(type: 'jsonb', typecast: 'json')]
    private array $payload;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $updatedAt;

    /**
     * @param array<array-key, mixed> $payload
     */
    public function __construct(int $userId, ?int $legalEntityId, array $payload)
    {
        $this->userId = $userId;
        $this->legalEntityId = $legalEntityId;
        $this->payload = $payload;
        $this->updatedAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUserId(): int
    {
        return $this->userId;
    }

    public function getLegalEntityId(): ?int
    {
        return $this->legalEntityId;
    }

    /**
     * @return array<array-key, mixed>
     */
    public function getPayload(): array
    {
        return $this->payload;
    }

    public function getUpdatedAt(): DateTimeImmutable
    {
        return $this->updatedAt;
    }

    /**
     * @param array<array-key, mixed> $payload
     */
    public function update(?int $legalEntityId, array $payload): void
    {
        $this->legalEntityId = $legalEntityId;
        $this->payload = $payload;
        $this->updatedAt = new DateTimeImmutable();
    }
}
