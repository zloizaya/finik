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

/**
 * Итоги импорта CSV-выгрузки чатов.
 */
final class ImboxChatCsvImportResult
{
    public int $rows = 0;
    public int $talks = 0;
    public int $conversationsCreated = 0;
    public int $conversationsUpdated = 0;
    public int $messagesCreated = 0;
    public int $messagesUpdated = 0;
    public int $participantsCreated = 0;
    public int $participantsUpdated = 0;
    public int $skippedEmpty = 0;
    public int $dealsResolved = 0;
    public int $dealsUnresolved = 0;
    public int $contactsResolved = 0;
    public int $responsibleResolved = 0;
    public int $responsibleUnresolved = 0;
    public int $attachmentsFound = 0;
    public int $attachmentsDownloaded = 0;
    public int $attachmentsSkipped = 0;
    public int $attachmentsFailed = 0;

    /** @var list<string> */
    public array $errors = [];

    /** @var list<string> */
    public array $attachmentErrors = [];

    /** @var array<string, int> */
    public array $unmatchedResponsible = [];

    /** @var array<string, int> */
    public array $unresolvedDeals = [];

    /** @var array<string, int> */
    public array $channels = [];

    public function error(string $message): void
    {
        $this->errors[] = $message;
    }

    public function unmatchedResponsibleName(string $name): void
    {
        if ($name === '') {
            return;
        }

        $this->unmatchedResponsible[$name] = ($this->unmatchedResponsible[$name] ?? 0) + 1;
    }

    public function unresolvedDeal(string $amoDealId): void
    {
        if ($amoDealId === '') {
            return;
        }

        $this->unresolvedDeals[$amoDealId] = ($this->unresolvedDeals[$amoDealId] ?? 0) + 1;
    }

    public function attachmentError(string $message): void
    {
        if (count($this->attachmentErrors) >= 50) {
            return;
        }

        $this->attachmentErrors[] = $message;
    }
}
