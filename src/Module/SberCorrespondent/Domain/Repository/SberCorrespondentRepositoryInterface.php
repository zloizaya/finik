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

namespace App\Module\SberCorrespondent\Domain\Repository;

use App\Module\SberCorrespondent\Domain\Entity\SberCorrespondent;

interface SberCorrespondentRepositoryInterface
{
    public function findById(int $id): ?SberCorrespondent;

    public function findByExternalId(?string $externalId): ?SberCorrespondent;

    public function findByInn(?string $inn): ?SberCorrespondent;

    public function findByName(?string $name): ?SberCorrespondent;

    public function findByCompositeKey(?string $inn, ?string $accountNumber): ?SberCorrespondent;

    public function save(SberCorrespondent $correspondent): void;

    /**
     * Поиск по наименованию/ИНН/номеру счёта с пагинацией.
     *
     * @return list<SberCorrespondent>
     */
    public function search(string $query, int $limit, int $offset): array;

    public function deleteAll(): void;
}