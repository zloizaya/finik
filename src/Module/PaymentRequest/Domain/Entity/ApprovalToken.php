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

namespace App\Module\PaymentRequest\Domain\Entity;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Table\Index;
use DateTimeImmutable;

/**
 * Одноразовый токен внешнего согласования заявки на оплату.
 *
 * Выдаётся на каждого согласующего текущего шага при переводе заявки в
 * pending. Ссылка с токеном уходит согласующему письмом/в мессенджер; по ней
 * можно посмотреть заявку и принять решение без входа в систему.
 *
 * Один активный токен на пару (request_id, approver_id): повторная генерация
 * прогорает прежний (usedAt выставляется на новый токен).
 */
#[Entity(table: 'approval_tokens')]
#[Index(['token'], unique: true, name: 'u_approval_tokens_token')]
class ApprovalToken
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'string', length: 64)]
    private string $token;

    #[Column(type: 'bigInteger')]
    private int $requestId;

    #[Column(type: 'bigInteger')]
    private int $approverId;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $expiresAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $usedAt = null;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    /**
     * Срок жизни токена в часах (24 ч).
     */
    public const TTL_HOURS = 24;

    public function __construct(
        string $token,
        int $requestId,
        int $approverId,
        DateTimeImmutable $createdAt,
        ?DateTimeImmutable $expiresAt = null,
    ) {
        $this->token = $token;
        $this->requestId = $requestId;
        $this->approverId = $approverId;
        $this->createdAt = $createdAt;
        $this->expiresAt = $expiresAt ?? $createdAt->modify('+' . self::TTL_HOURS . ' hours');
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getToken(): string
    {
        return $this->token;
    }

    public function getRequestId(): int
    {
        return $this->requestId;
    }

    public function getApproverId(): int
    {
        return $this->approverId;
    }

    public function getExpiresAt(): DateTimeImmutable
    {
        return $this->expiresAt;
    }

    public function getUsedAt(): ?DateTimeImmutable
    {
        return $this->usedAt;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function isUsed(): bool
    {
        return $this->usedAt !== null;
    }

    public function isExpired(DateTimeImmutable $now): bool
    {
        return $this->expiresAt < $now;
    }

    public function markUsed(DateTimeImmutable $at): void
    {
        $this->usedAt = $at;
    }

    /**
     * «Прогорание» токена при регенерации: прежний становится невалидным.
     */
    public function burn(DateTimeImmutable $at): void
    {
        if ($this->usedAt === null) {
            $this->usedAt = $at;
        }
    }
}