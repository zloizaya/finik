<?php

declare(strict_types=1);

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace App\Module\Contact\Domain\Service;

use App\Module\Contact\Domain\Entity\Contact;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;

interface ContactServiceInterface
{
    /**
     * @param list<string>|null $tags
     * @param array<string, mixed>|null $customFields
     */
    public function create(
        string $fullName,
        ?string $position = null,
        ?string $phone = null,
        ?string $email = null,
        ?int $counterpartyId = null,
        ?int $responsibleId = null,
        bool $isAvailableForAll = true,
        ?array $tags = null,
        ?string $notes = null,
        ?array $customFields = null,
    ): Contact;

    /**
     * @return PaginatedResult<Contact>
     */
    public function searchPage(
        PaginationParams $params,
        string $search = '',
        ?int $counterpartyId = null,
        ?string $status = null,
        bool $standalone = false,
    ): PaginatedResult;

    public function findById(int $id): ?Contact;

    /**
     * Переданные null-значения очищают поле; отсутствующие в $fields ключи не изменяются.
     *
     * @param array<string, mixed> $fields
     */
    public function update(int $id, array $fields): Contact;

    public function delete(int $id): void;

    public function restore(int $id): void;

    public function linkToCounterparty(int $id, ?int $counterpartyId): Contact;
}
