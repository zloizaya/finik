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

use App\Module\Uis\Domain\Entity\UisSettings;

interface UisSettingsServiceInterface
{
    public function get(): UisSettings;

    public function save(UisSettings $settings): void;

    public function isEnabled(): bool;

    public function getApiEndpoint(): string;

    public function hasToken(): bool;

    public function getToken(): ?string;

    public function setToken(?string $token): void;

    public function getWebhookSecret(): ?string;

    public function ensureWebhookSecret(): string;

    /**
     * @return array<string, string>
     */
    public function getEmployeeMap(): array;

    /**
     * @param array<string, string> $map
     */
    public function setEmployeeMap(array $map): void;

    public function getEmployeeExtension(int $userId): ?string;

    public function findUserIdByExtension(string $extension): ?int;
}
