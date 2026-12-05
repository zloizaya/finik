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

final readonly class ImboxSyncResult
{
    public function __construct(
        public int $conversationsCreated = 0,
        public int $conversationsUpdated = 0,
        public int $messagesCreated = 0,
        public int $messagesUpdated = 0,
        public int $participantsCreated = 0,
        public int $participantsUpdated = 0,
        public int $errors = 0,
    ) {
    }

    public function merge(self $other): self
    {
        return new self(
            conversationsCreated: $this->conversationsCreated + $other->conversationsCreated,
            conversationsUpdated: $this->conversationsUpdated + $other->conversationsUpdated,
            messagesCreated: $this->messagesCreated + $other->messagesCreated,
            messagesUpdated: $this->messagesUpdated + $other->messagesUpdated,
            participantsCreated: $this->participantsCreated + $other->participantsCreated,
            participantsUpdated: $this->participantsUpdated + $other->participantsUpdated,
            errors: $this->errors + $other->errors,
        );
    }

    /**
     * @return array<string, int>
     */
    public function toArray(): array
    {
        return [
            'conversationsCreated' => $this->conversationsCreated,
            'conversationsUpdated' => $this->conversationsUpdated,
            'messagesCreated' => $this->messagesCreated,
            'messagesUpdated' => $this->messagesUpdated,
            'participantsCreated' => $this->participantsCreated,
            'participantsUpdated' => $this->participantsUpdated,
            'errors' => $this->errors,
        ];
    }
}
