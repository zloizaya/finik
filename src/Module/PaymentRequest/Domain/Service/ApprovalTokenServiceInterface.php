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

namespace App\Module\PaymentRequest\Domain\Service;

use App\Module\PaymentRequest\Domain\Entity\ApprovalToken;
use DateTimeImmutable;

/**
 * Жизненный цикл токенов внешнего согласования.
 *
 * Один активный токен на пару (request, approver): повторная генерация
 * «прогорает» прежний (used_at). Токен используется для построения публичной
 * ссылки, которая уходит согласующему письмом/в мессенджер.
 */
interface ApprovalTokenServiceInterface
{
    /**
     * Выдаёт новый токен для согласующего (прежние активные — прогорают).
     */
    public function issue(int $requestId, int $approverId, ?DateTimeImmutable $now = null): ApprovalToken;

    /**
     * Активный токен пары (request, approver) для отображения ссылки в UI.
     */
    public function findActive(int $requestId, int $approverId): ?ApprovalToken;

    /**
     * Токен по значению.
     *
     * @throws \App\Module\PaymentRequest\Domain\Exception\ApprovalTokenNotFoundException 404
     */
    public function findByToken(string $token): ApprovalToken;

    /**
     * Помечает токен использованным (одноразовость).
     *
     * @throws \App\Module\PaymentRequest\Domain\Exception\ApprovalTokenNotFoundException 404
     */
    public function useToken(string $token, DateTimeImmutable $at): void;

    /**
     * Удаляет все токены заявки (переподача / смена маршрута).
     */
    public function purgeByRequest(int $requestId): void;
}