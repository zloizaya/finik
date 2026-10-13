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

namespace App\Module\Bot\Domain\Entity;

use App\Module\Bot\Domain\Enum\BotProvider;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\ORM\Entity\Behavior\CreatedAt;
use Cycle\ORM\Entity\Behavior\UpdatedAt;
use DateTimeImmutable;
use InvalidArgumentException;

/**
 * Привязка аккаунта мессенджера к пользователю Finik.
 *
 * Один пользователь мессенджера привязан к одному пользователю Finik
 * (уникальный индекс `provider + external_user_id`), но один сотрудник может
 * использовать бота из нескольких мессенджеров.
 */
#[Entity(table: 'bot_user_links')]
#[CreatedAt(field: 'createdAt', column: 'created_at')]
#[UpdatedAt(field: 'updatedAt', column: 'updated_at')]
class BotUserLink
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    /** Провайдер хранится строкой: `#[Column(type: 'enum')]` не гидратируется из varchar. */
    #[Column(type: 'string', length: 20)]
    private string $provider;

    #[Column(type: 'string', length: 100)]
    private string $externalUserId;

    #[Column(type: 'integer')]
    private int $userId;

    #[Column(type: 'string', length: 100, nullable: true)]
    private ?string $displayName = null;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    public function __construct(
        string $provider,
        string $externalUserId,
        int $userId,
        ?string $displayName = null,
    ) {
        $providerValue = trim($provider);
        if ($providerValue === '') {
            throw new InvalidArgumentException('Bot provider must not be empty.');
        }
        if (trim($externalUserId) === '') {
            throw new InvalidArgumentException('External user id must not be empty.');
        }
        if ($userId <= 0) {
            throw new InvalidArgumentException('User id must be positive.');
        }

        $this->provider = $providerValue;
        $this->externalUserId = trim($externalUserId);
        $this->userId = $userId;
        $this->displayName = $displayName === null || trim($displayName) === '' ? null : trim($displayName);
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getProvider(): BotProvider
    {
        return BotProvider::from($this->provider);
    }

    public function getProviderValue(): string
    {
        return $this->provider;
    }

    public function getExternalUserId(): string
    {
        return $this->externalUserId;
    }

    public function getUserId(): int
    {
        return $this->userId;
    }

    public function getDisplayName(): ?string
    {
        return $this->displayName;
    }

    public function changeDisplayName(?string $displayName): void
    {
        $this->displayName = $displayName === null || trim($displayName) === '' ? null : trim($displayName);
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?DateTimeImmutable
    {
        return $this->updatedAt;
    }
}