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

namespace App\Module\Job\OneC\Domain\Service;

use App\Module\Job\OneC\Domain\ValueObject\OneCDealImportResult;

interface OneCDealImportServiceInterface
{
    /**
     * Импорт `<Сделки>` из CommerceML 3.1.
     *
     * Идемпотентен по `deals.external_id`: повторная загрузка обновляет
     * существующую сделку. `dryRun` не пишет данные; неизвестные справочники
     * дают ошибку строки, если не передан `createMissingDictionaries`.
     */
    public function import(
        string $xml,
        bool $dryRun = false,
        bool $createMissingDictionaries = false,
        ?int $actorId = null,
    ): OneCDealImportResult;
}
