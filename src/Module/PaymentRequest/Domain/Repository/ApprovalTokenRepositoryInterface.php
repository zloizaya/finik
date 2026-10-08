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

namespace App\Module\PaymentRequest\Domain\Repository;

use App\Module\PaymentRequest\Domain\Entity\ApprovalToken;

interface ApprovalTokenRepositoryInterface
{
    public function findByToken(string $token): ?ApprovalToken;

/**
     * Активные (неиспользованные) токены пары request+approver.
     *
     * @return list<ApprovalToken>
     */
    public function findActive(int $requestId, int $approverId): array;

    /**
     * Все токены заявки (для очистки при переподаче).
     *
     * @return list<ApprovalToken>
     */
    public function findByRequest(int $requestId): array;

    public function save(ApprovalToken $token): void;

    public function delete(ApprovalToken $token): void;
}