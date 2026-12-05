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

namespace App\Module\Crm\Domain\Service;

use App\Module\Crm\Domain\ValueObject\AmoAccountInfo;
use App\Module\Crm\Domain\ValueObject\AmoConnectionState;

/**
 * Подключение к amoCRM по долгоживущему токену (без OAuth).
 */
interface AmoConnectionServiceInterface
{
    public function getState(): AmoConnectionState;

    /**
     * Проверяет токен read-only запросом и сохраняет подключение.
     */
    public function connect(string $subdomain, string $token, ?int $userId = null): AmoConnectionState;

    /**
     * Проверяет токен без сохранения.
     */
    public function test(string $subdomain, string $token): AmoAccountInfo;

    /**
     * Проверяет сохранённое подключение и обновляет его статус.
     */
    public function testSaved(): AmoAccountInfo;

    public function disconnect(): void;

    /**
     * Расшифрованный токен для фонового импорта. Использовать только внутри
     * сервисов импорта, никогда не возвращать в API.
     */
    public function getAccessToken(): ?string;
}
