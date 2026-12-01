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

namespace App\Module\CrmAutomation\Domain\Service;

use InvalidArgumentException;

/**
 * Проверка URL исходящих HTTP/webhook-запросов (SSRF).
 */
interface OutboundUrlValidatorInterface
{
    /**
     * Быстрая проверка без DNS: https, не IP-литерал приватной сети,
     * не localhost/служебные имена. Используется при сохранении правила.
     *
     * @throws InvalidArgumentException
     */
    public function assertSafeSyntax(string $url): void;

    /**
     * Полная проверка с DNS-резолвом — перед фактическим запросом.
     * Возвращает проверенные IP-адреса для закрепления в curl (anti-rebinding).
     *
     * @return list<string>
     * @throws InvalidArgumentException
     */
    public function resolveAndAssert(string $url): array;
}
