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

namespace App\Module\Idempotency\Domain\Entity;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use DateTimeImmutable;

/**
 * Запоминание одного POST-запроса по ключу идемпотентности клиента.
 *
 * Пока `responseStatus` === null, запрос считается «в работе»: параллельный повтор
 * с тем же ключом получает конфликт. После успешного ответа тело и код сохраняются,
 * и последующие повторы отдают их без повторного выполнения операции. Запись живёт
 * `expiresAt` (по умолчанию 24 часа), после чего ключ можно использовать снова.
 */
#[Entity(table: 'idempotency_keys')]
class IdempotencyKey
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(name: 'idempotency_key', type: 'string(255)')]
    private string $key;

    /** Пользователь, создавший ключ; null — анонимный запрос (без аутентификации). */
    #[Column(name: 'user_id', type: 'string(64)', nullable: true)]
    private string|null $userId;

    /** `METHOD /path`, для которого был создан ключ. */
    #[Column(type: 'string(255)')]
    private string $endpoint;

    /** sha256 от метода, пути и тела запроса. */
    #[Column(type: 'string(64)')]
    private string $requestHash;

    #[Column(type: 'integer', nullable: true)]
    private ?int $responseStatus = null;

    #[Column(type: 'text', nullable: true)]
    private ?string $responseBody = null;

    #[Column(type: 'string(255)', nullable: true)]
    private ?string $responseContentType = null;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $expiresAt;

    /**
     * @param int|null $responseStatus null — запрос ещё выполняется
     */
    public function __construct(
        string $key,
        string $endpoint,
        string $requestHash,
        DateTimeImmutable $createdAt,
        DateTimeImmutable $expiresAt,
        string|null $userId = null,
        int|null $responseStatus = null,
        string|null $responseBody = null,
        string|null $responseContentType = null,
    ) {
        $this->key = $key;
        $this->endpoint = $endpoint;
        $this->requestHash = $requestHash;
        $this->createdAt = $createdAt;
        $this->expiresAt = $expiresAt;
        $this->userId = $userId;
        $this->responseStatus = $responseStatus;
        $this->responseBody = $responseBody;
        $this->responseContentType = $responseContentType;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getKey(): string
    {
        return $this->key;
    }

    public function getUserId(): string|null
    {
        return $this->userId;
    }

    public function getEndpoint(): string
    {
        return $this->endpoint;
    }

    public function getRequestHash(): string
    {
        return $this->requestHash;
    }

    public function getResponseStatus(): int|null
    {
        return $this->responseStatus;
    }

    public function getResponseBody(): string|null
    {
        return $this->responseBody;
    }

    public function getResponseContentType(): string|null
    {
        return $this->responseContentType;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getExpiresAt(): DateTimeImmutable
    {
        return $this->expiresAt;
    }

    public function isExpired(DateTimeImmutable $now): bool
    {
        return $this->expiresAt <= $now;
    }

    /** Ответ получен — запрос больше не «в работе». */
    public function isCompleted(): bool
    {
        return $this->responseStatus !== null;
    }

    public function matchesRequest(string $requestHash): bool
    {
        return $this->requestHash === $requestHash;
    }

    /**
     * Сохранить успешный ответ для последующих повторов.
     */
    public function complete(int $status, string $body, string|null $contentType = null): void
    {
        $this->responseStatus = $status;
        $this->responseBody = $body;
        $this->responseContentType = $contentType;
    }
}
