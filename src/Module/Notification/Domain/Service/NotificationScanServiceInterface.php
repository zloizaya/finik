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

namespace App\Module\Notification\Domain\Service;

use DateTimeImmutable;

/**
 * Периодические события: уведомлений у них нет «момента наступления» в коде
 * операции, поэтому их порождает периодический скан (cron `notification:scan`).
 */
interface NotificationScanServiceInterface
{
    /**
     * `contract.expiring` — активные договоры с истекающим сроком.
     *
     * @return int число отправленных событий
     */
    public function scanExpiringContracts(DateTimeImmutable $asOf, int $daysAhead = 30): int;

    /**
     * `balance.low` — остаток активного кошелька ниже порога из правила.
     *
     * @return int число отправленных событий
     */
    public function scanLowBalances(DateTimeImmutable $asOf): int;
}
