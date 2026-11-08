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

namespace App\Module\DaData\Domain\Service;

interface DaDataSettingsServiceInterface
{
    public function isEnabled(): bool;

    public function setEnabled(bool $enabled): void;

    public function hasApiKey(): bool;

    public function getApiKey(): string;

    public function setApiKey(?string $apiKey): void;

    public function hasSecret(): bool;

    public function getSecret(): string;

    public function setSecret(?string $secret): void;

    public function getSuggestionsUrl(): string;

    public function setSuggestionsUrl(?string $url): void;

    public function getCleanerUrl(): string;

    public function setCleanerUrl(?string $url): void;

    public function isConfigured(): bool;
}
