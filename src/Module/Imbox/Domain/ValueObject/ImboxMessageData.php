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

namespace App\Module\Imbox\Domain\ValueObject;

use App\Module\Imbox\Domain\Enum\MessageDirection;
use App\Module\Imbox\Domain\Enum\MessageSenderType;
use DateTimeImmutable;

/**
 * Нормализованное сообщение внешнего канала.
 */
final readonly class ImboxMessageData
{
    /**
     * @param array<array-key, mixed>|null $mediaMetadata
     * @param array<array-key, mixed>|null $rawPayload
     */
    public function __construct(
        public string $externalId,
        public MessageDirection $direction,
        public MessageSenderType $senderType,
        public ?string $text,
        public ?string $senderName,
        public ?string $senderAvatarUrl,
        public ?string $mediaUrl,
        public ?string $mediaType,
        public ?array $mediaMetadata,
        public ?string $deliveryStatus,
        public DateTimeImmutable $createdAt,
        public ?array $rawPayload,
        public ?string $authorExternalId,
        public ?string $authorType,
        public ?string $authorPhone,
        public ?string $authorEmail,
    ) {
    }

    public function preview(): string
    {
        $text = trim((string) $this->text);
        if ($text !== '') {
            return $text;
        }

        return match ($this->mediaType) {
            'picture', 'image' => '[изображение]',
            'video' => '[видео]',
            'voice', 'audio' => '[аудио]',
            'file' => '[файл]',
            'sticker' => '[стикер]',
            'location' => '[геолокация]',
            'contact' => '[контакт]',
            default => '[сообщение]',
        };
    }
}
