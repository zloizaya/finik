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

namespace App\Module\Imbox\Domain\Exception;

use DomainException;

class ImboxException extends DomainException
{
    private int $httpStatusCode = 422;

    /** @var array<string, mixed> */
    private array $errorData = [];

    public function getHttpStatusCode(): int
    {
        return $this->httpStatusCode;
    }

    /**
     * @return array<string, mixed>
     */
    public function getErrorData(): array
    {
        return $this->errorData;
    }

    protected function withStatus(int $status): static
    {
        $this->httpStatusCode = $status;

        return $this;
    }

    /**
     * @param array<string, mixed> $data
     */
    protected function withErrorData(array $data): static
    {
        $this->errorData = $data;

        return $this;
    }

    public static function conversationNotFound(int $id): self
    {
        return (new self('Беседа #' . $id . ' не найдена.'))->withStatus(404);
    }

    public static function accessDenied(int $id): self
    {
        return (new self('Нет доступа к беседе #' . $id . '.'))->withStatus(403);
    }

    public static function attachmentNotFound(int $id): self
    {
        return (new self('Вложение #' . $id . ' не найдено.'))->withStatus(404);
    }

    public static function linkedEntityNotFound(string $type, int $id): self
    {
        return (new self('Связанная сущность ' . $type . ' #' . $id . ' не найдена.'))->withStatus(404);
    }

    public static function assigneeNotFound(int $id): self
    {
        return (new self('Ответственный #' . $id . ' не найден.'))->withStatus(422);
    }

    public static function invalidLinkType(string $type): self
    {
        return (new self('Неизвестный тип связи: ' . $type . '.'))->withStatus(422);
    }

    public static function amocrmNotConfigured(): self
    {
        return (new self('amoCRM не подключён: синхронизация чатов недоступна.'))->withStatus(422);
    }

    public static function syncFailed(string $message): self
    {
        return (new self('Не удалось синхронизировать чаты: ' . $message))->withStatus(422);
    }
}
