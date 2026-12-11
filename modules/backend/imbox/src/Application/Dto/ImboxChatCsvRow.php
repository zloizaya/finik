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

namespace App\Module\Imbox\Application\Dto;

use DateTimeImmutable;

/**
 * Одна строка CSV-выгрузки чатов amoCRM (одно сообщение).
 */
final readonly class ImboxChatCsvRow
{
    /**
     * @param array<string, string> $raw
     */
    public function __construct(
        public int $rowNumber,
        public DateTimeImmutable $date,
        public string $direction,
        public string $author,
        public string $role,
        public string $channel,
        public string $amoDealId,
        public string $dealTitle,
        public string $contactName,
        public string $phone,
        public string $responsibleName,
        public string $stage,
        public string $text,
        public string $mediaUrl,
        public string $talkId,
        public string $link,
        public array $raw,
    ) {
    }

    public function hasContent(): bool
    {
        return trim($this->text) !== '' || trim($this->mediaUrl) !== '';
    }

    public function isOutgoing(): bool
    {
        return mb_strtolower(trim($this->direction)) === 'исходящее';
    }
}
