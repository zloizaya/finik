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

namespace App\Module\Uis\Application\Service;

use App\Module\Uis\Domain\Entity\UisCallLog;
use App\Module\Uis\Domain\Exception\UisApiException;
use App\Module\Uis\Domain\Exception\UisNotConfiguredException;

interface UisCallServiceInterface
{
    /**
     * Upsert журнала звонка по событию webhook и публикация BusinessEvent.
     *
     * @param array<array-key, mixed> $payload
     *
     * @return UisCallLog|null null, если payload не содержит идентификатор звонка
     */
    public function handleWebhookEvent(array $payload): ?UisCallLog;

    /**
     * Инициирует исходящий звонок с внутреннего номера.
     *
     * @throws UisApiException
     * @throws UisNotConfiguredException
     */
    public function initiateCallback(
        string $fromExtension,
        string $toNumber,
        ?int $dealId = null,
        ?int $counterpartyId = null,
    ): UisCallLog;
}
