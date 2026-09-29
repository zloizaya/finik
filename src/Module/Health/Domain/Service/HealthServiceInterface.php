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

namespace App\Module\Health\Domain\Service;

/**
 * Проверки состояния приложения для оркестратора (Этап E3).
 *
 * - `checkHealth()` — liveness: процесс отвечает, БД доступна;
 * - `checkReadiness()` — readiness: БД доступна и все миграции применены.
 */
interface HealthServiceInterface
{
    /**
     * Liveness-проверка.
     *
     * @return array{status: string, db: string, timestamp: string}
     */
    public function checkHealth(): array;

    /**
     * Readiness-проверка.
     *
     * @return array{
     *     status: string,
     *     db: string,
     *     migrations: array{applied: int, total: int, latest: string|null},
     *     timestamp: string
     * }
     */
    public function checkReadiness(): array;
}
