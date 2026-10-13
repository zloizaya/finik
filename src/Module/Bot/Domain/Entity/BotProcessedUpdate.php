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

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\ORM\Entity\Behavior\CreatedAt;
use DateTimeImmutable;
use InvalidArgumentException;

/**
 * Ключ идемпотентности webhook'а: обновление мессенджера уже принято.
 *
 * Мессенджер повторяет вызов, пока не получил быстрый 200 — при таймауте
 * сети или рестарте воркера повтор приходит уже после создания транзакции.
 * Уникальный индекс `(provider, update_id)` гарантирует, что второй вызов
 * не приведёт к дубликату.
 */
#[Entity(table: 'bot_processed_updates')]
#[CreatedAt(field: 'processedAt', column: 'processed_at')]
class BotProcessedUpdate
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    /** Провайдер хранится строкой: `#[Column(type: 'enum')]` не гидратируется из varchar. */
    #[Column(type: 'string', length: 20)]
    private string $provider;

    #[Column(type: 'string', length: 64)]
    private string $updateId;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $processedAt;

    public function __construct(string $provider, string $updateId, DateTimeImmutable $processedAt)
    {
        if (trim($provider) === '') {
            throw new InvalidArgumentException('Bot provider must not be empty.');
        }
        if (trim($updateId) === '') {
            throw new InvalidArgumentException('Update id must not be empty.');
        }

        $this->provider = trim($provider);
        $this->updateId = trim($updateId);
        $this->processedAt = $processedAt;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getProvider(): string
    {
        return $this->provider;
    }

    public function getUpdateId(): string
    {
        return $this->updateId;
    }

    public function getProcessedAt(): DateTimeImmutable
    {
        return $this->processedAt;
    }
}
