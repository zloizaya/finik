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

namespace App\Module\Salebot\Domain\Service;

use DateTimeImmutable;

interface SalebotSettingsServiceInterface
{
    public function isEnabled(): bool;

    public function setEnabled(bool $enabled): void;

    public function hasApiKey(): bool;

    public function getApiKey(): ?string;

    public function setApiKey(?string $apiKey): void;

    public function getWebhookToken(): ?string;

    /** Создаёт токен при первом обращении и возвращает его. */
    public function ensureWebhookToken(): string;

    public function rotateWebhookToken(): string;

    public function getDefaultGroupId(): ?string;

    public function setDefaultGroupId(?string $groupId): void;

    public function getLastSyncAt(): ?DateTimeImmutable;

    public function markSyncedAt(DateTimeImmutable $at): void;

    public function isDealCreatedNotificationEnabled(): bool;

    public function setDealCreatedNotificationEnabled(bool $enabled): void;

    public function isDealStageNotificationEnabled(): bool;

    public function setDealStageNotificationEnabled(bool $enabled): void;

    public function isTaskCreatedNotificationEnabled(): bool;

    public function setTaskCreatedNotificationEnabled(bool $enabled): void;

    public function getDealCreatedTemplate(): string;

    public function setDealCreatedTemplate(string $template): void;

    public function getDealStageTemplate(): string;

    public function setDealStageTemplate(string $template): void;

    public function getTaskCreatedTemplate(): string;

    public function setTaskCreatedTemplate(string $template): void;
}
