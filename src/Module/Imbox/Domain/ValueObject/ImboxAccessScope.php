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

/**
 * Какие связанные сущности пользователю разрешено видеть.
 *
 * Беседа без связей видна всем, у кого есть доступ к imbox. Если беседа
 * привязана к сделке, решает доступ к сделке; иначе — к контакту; иначе —
 * к контрагенту.
 */
final readonly class ImboxAccessScope
{
    public function __construct(
        public bool $canViewDeal,
        public bool $canViewContact,
        public bool $canViewCounterparty,
    ) {
    }

    public static function all(): self
    {
        return new self(true, true, true);
    }

    /**
     * @param array<array-key, mixed> $filters
     *
     * @return array<array-key, mixed>
     */
    public function applyTo(array $filters): array
    {
        $filters['canViewDeal'] = $this->canViewDeal;
        $filters['canViewContact'] = $this->canViewContact;
        $filters['canViewCounterparty'] = $this->canViewCounterparty;

        return $filters;
    }

    public function allows(\App\Module\Imbox\Domain\Entity\ImboxConversation $conversation): bool
    {
        $dealId = $conversation->getDealId();
        if ($dealId !== null) {
            return $this->canViewDeal;
        }

        $contactId = $conversation->getContactId();
        $counterpartyId = $conversation->getCounterpartyId();

        if ($contactId !== null) {
            return $this->canViewContact;
        }

        if ($counterpartyId !== null) {
            return $this->canViewCounterparty;
        }

        return true;
    }
}
