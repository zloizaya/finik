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

use App\Module\Crm\Domain\Enum\CrmProvider;

/**
 * Настройки интеграции с CRM.
 *
 * Хранятся динамическими ключами в таблице `settings` (как у ботов),
 * секреты шифруются SecretBox: crm.provider.enabled.{provider},
 * crm.webhook_secret.{provider}, crm.default_due_days, crm.default_wallet_id,
 * crm.handle_stage_changed.
 */
interface CrmSettingsServiceInterface
{
    /** Максимальный срок отсрочки планового платежа (дней). */
    public const MAX_DUE_DAYS = 3650;

    public function isEnabled(CrmProvider $provider): bool;

    public function setEnabled(CrmProvider $provider, bool $enabled): void;

    public function getWebhookSecret(CrmProvider $provider): ?string;

    /**
     * Есть ли секрет, без расшифровки (не падает при смене мастер-ключа).
     */
    public function hasWebhookSecret(CrmProvider $provider): bool;

    /**
     * null / пустая строка — удаляет секрет.
     */
    public function setWebhookSecret(CrmProvider $provider, ?string $secret): void;

    public function generateWebhookSecret(CrmProvider $provider): string;

    public function getDefaultDueDays(): int;

    /**
     * @throws \App\Module\Crm\Domain\Exception\CrmInvalidSettingException
     */
    public function setDefaultDueDays(int $days): void;

    public function getDefaultWalletId(): ?int;

    /**
     * @throws \App\Module\Crm\Domain\Exception\CrmInvalidSettingException
     */
    public function setDefaultWalletId(?int $walletId): void;

    public function isStageChangeTrackingEnabled(): bool;

    public function setStageChangeTrackingEnabled(bool $enabled): void;
}
