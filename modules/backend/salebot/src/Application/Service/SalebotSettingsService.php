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

namespace App\Module\Salebot\Application\Service;

use App\Module\Salebot\Domain\Service\SalebotSettingsServiceInterface;
use App\Module\Settings\Domain\Entity\Setting;
use App\Module\Settings\Domain\Repository\SettingRepositoryInterface;
use App\Shared\Security\SecretBox;
use DateTimeImmutable;

use function base64_encode;
use function random_bytes;
use function rtrim;
use function strtr;
use function trim;

final readonly class SalebotSettingsService implements SalebotSettingsServiceInterface
{
    public const KEY_ENABLED = 'salebot.enabled';
    public const KEY_API_KEY = 'salebot.api_key';
    public const KEY_WEBHOOK_TOKEN = 'salebot.webhook_token';
    public const KEY_DEFAULT_GROUP = 'salebot.default_group_id';
    public const KEY_LAST_SYNC_AT = 'salebot.last_sync_at';
    public const KEY_NOTIFY_DEAL_CREATED = 'salebot.notify.deal_created';
    public const KEY_NOTIFY_DEAL_STAGE = 'salebot.notify.deal_stage';
    public const KEY_NOTIFY_TASK_CREATED = 'salebot.notify.task_created';
    public const KEY_TEMPLATE_DEAL_CREATED = 'salebot.template.deal_created';
    public const KEY_TEMPLATE_DEAL_STAGE = 'salebot.template.deal_stage';
    public const KEY_TEMPLATE_TASK_CREATED = 'salebot.template.task_created';

    public const DEFAULT_TEMPLATE_DEAL_CREATED = 'Сделка «{title}» создана. Сумма: {amount} {currency}.';
    public const DEFAULT_TEMPLATE_DEAL_STAGE = 'Сделка «{title}» перешла на этап «{stage}».';
    public const DEFAULT_TEMPLATE_TASK_CREATED = 'Новая задача: {title}. Срок: {dueDate}.';

    public function __construct(
        private SettingRepositoryInterface $settingRepository,
        private SecretBox $secretBox,
    ) {
    }

    public function isEnabled(): bool
    {
        return $this->rawGet(self::KEY_ENABLED) === '1';
    }

    public function setEnabled(bool $enabled): void
    {
        $this->put(self::KEY_ENABLED, $enabled ? '1' : '0');
    }

    public function hasApiKey(): bool
    {
        $raw = $this->rawGet(self::KEY_API_KEY);

        return $raw !== null && trim($raw) !== '';
    }

    public function getApiKey(): ?string
    {
        $raw = $this->rawGet(self::KEY_API_KEY);
        if ($raw === null || trim($raw) === '') {
            return null;
        }

        $values = $this->secretBox->decrypt($raw);
        $value = $values['v'] ?? null;

        return $value !== null && trim($value) !== '' ? $value : null;
    }

    public function setApiKey(?string $apiKey): void
    {
        if ($apiKey === null || trim($apiKey) === '') {
            $this->put(self::KEY_API_KEY, null);

            return;
        }

        $this->put(self::KEY_API_KEY, $this->secretBox->encrypt(['v' => trim($apiKey)]));
    }

    public function getWebhookToken(): ?string
    {
        $token = $this->rawGet(self::KEY_WEBHOOK_TOKEN);

        return $token === null || trim($token) === '' ? null : $token;
    }

    public function ensureWebhookToken(): string
    {
        $token = $this->getWebhookToken();
        if ($token !== null) {
            return $token;
        }

        return $this->rotateWebhookToken();
    }

    public function rotateWebhookToken(): string
    {
        $token = rtrim(strtr(base64_encode(random_bytes(24)), '+/', '-_'), '=');
        $this->put(self::KEY_WEBHOOK_TOKEN, $token);

        return $token;
    }

    public function getDefaultGroupId(): ?string
    {
        $value = $this->rawGet(self::KEY_DEFAULT_GROUP);

        return $value === null || trim($value) === '' ? null : $value;
    }

    public function setDefaultGroupId(?string $groupId): void
    {
        $this->put(self::KEY_DEFAULT_GROUP, $groupId === null || trim($groupId) === '' ? null : trim($groupId));
    }

    public function getLastSyncAt(): ?DateTimeImmutable
    {
        $value = $this->rawGet(self::KEY_LAST_SYNC_AT);
        if ($value === null || trim($value) === '') {
            return null;
        }

        $date = DateTimeImmutable::createFromFormat(DATE_ATOM, $value);

        return $date === false ? null : $date;
    }

    public function markSyncedAt(DateTimeImmutable $at): void
    {
        $this->put(self::KEY_LAST_SYNC_AT, $at->format(DATE_ATOM));
    }

    public function isDealCreatedNotificationEnabled(): bool
    {
        return $this->rawGet(self::KEY_NOTIFY_DEAL_CREATED) === '1';
    }

    public function setDealCreatedNotificationEnabled(bool $enabled): void
    {
        $this->put(self::KEY_NOTIFY_DEAL_CREATED, $enabled ? '1' : '0');
    }

    public function isDealStageNotificationEnabled(): bool
    {
        return $this->rawGet(self::KEY_NOTIFY_DEAL_STAGE) === '1';
    }

    public function setDealStageNotificationEnabled(bool $enabled): void
    {
        $this->put(self::KEY_NOTIFY_DEAL_STAGE, $enabled ? '1' : '0');
    }

    public function isTaskCreatedNotificationEnabled(): bool
    {
        return $this->rawGet(self::KEY_NOTIFY_TASK_CREATED) === '1';
    }

    public function setTaskCreatedNotificationEnabled(bool $enabled): void
    {
        $this->put(self::KEY_NOTIFY_TASK_CREATED, $enabled ? '1' : '0');
    }

    public function getDealCreatedTemplate(): string
    {
        return $this->rawGet(self::KEY_TEMPLATE_DEAL_CREATED) ?? self::DEFAULT_TEMPLATE_DEAL_CREATED;
    }

    public function setDealCreatedTemplate(string $template): void
    {
        $this->put(self::KEY_TEMPLATE_DEAL_CREATED, trim($template) === '' ? null : trim($template));
    }

    public function getDealStageTemplate(): string
    {
        return $this->rawGet(self::KEY_TEMPLATE_DEAL_STAGE) ?? self::DEFAULT_TEMPLATE_DEAL_STAGE;
    }

    public function setDealStageTemplate(string $template): void
    {
        $this->put(self::KEY_TEMPLATE_DEAL_STAGE, trim($template) === '' ? null : trim($template));
    }

    public function getTaskCreatedTemplate(): string
    {
        return $this->rawGet(self::KEY_TEMPLATE_TASK_CREATED) ?? self::DEFAULT_TEMPLATE_TASK_CREATED;
    }

    public function setTaskCreatedTemplate(string $template): void
    {
        $this->put(self::KEY_TEMPLATE_TASK_CREATED, trim($template) === '' ? null : trim($template));
    }

    private function rawGet(string $key): ?string
    {
        return $this->settingRepository->findByKey($key)?->getValue();
    }

    private function put(string $key, ?string $value): void
    {
        $setting = $this->settingRepository->findByKey($key);

        if ($value === null) {
            if ($setting !== null) {
                $this->settingRepository->delete($setting);
            }

            return;
        }

        if ($setting === null) {
            $this->settingRepository->save(new Setting($key, $value));

            return;
        }

        $setting->changeValue($value);
        $this->settingRepository->save($setting);
    }
}
