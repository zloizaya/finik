<?php

declare(strict_types=1);

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace App\Module\Contact\Domain\Repository;

use App\Module\Contact\Domain\Entity\Contact;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;

interface ContactRepositoryInterface
{
    public function findById(int $id): ?Contact;

    public function findWithDeleted(int $id): ?Contact;

    public function findByEmail(string $email): ?Contact;

    public function findByPhone(string $phone): ?Contact;

    public function findByFullName(string $fullName): ?Contact;

    /**
     * @param PaginationParams $params
     * @param string $query поиск по ФИО, телефону, email, должности
     * @param int|null $counterpartyId фильтр по контрагенту
     * @param string|null $status active|archived
     * @param bool $standalone только контакты без контрагента
     * @return PaginatedResult<Contact>
     */
    public function searchPage(
        PaginationParams $params,
        string $query = '',
        ?int $counterpartyId = null,
        ?string $status = null,
        bool $standalone = false,
    ): PaginatedResult;

    public function existsPhone(string $phone, ?int $exceptId = null): bool;

    public function existsEmail(string $email, ?int $exceptId = null): bool;

    public function save(Contact $contact): void;

    public function delete(Contact $contact): void;
}
