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

namespace App\Module\Crm\Application\Service;

use App\Module\Crm\Domain\Enum\CrmProvider;
use App\Module\Crm\Domain\Exception\CrmInvalidSettingException;
use App\Module\Crm\Domain\Service\CrmSettingsServiceInterface;
use App\Module\Settings\Domain\Entity\Setting;
use App\Module\Settings\Domain\Repository\SettingRepositoryInterface;
use App\Module\Wallet\Domain\Repository\WalletRepositoryInterface;
use App\Shared\Security\SecretBox;

use function base64_encode;
use function is_string;
use function random_bytes;
use function sprintf;
use function trim;

/**
 * Настройки интеграции с CRM поверх таблицы `settings`.
 *
 * Ключи динамические (зависят от провайдера), секреты шифруются {@see SecretBox}
 * и в API не отдаются — только признак наличия. В БД хранятся только оверрайды.
 */
final readonly class CrmSettingsService implements CrmSettingsServiceInterface
{
    public const KEY_ENABLED = 'crm.provider.enabled.%s';
    public const KEY_WEBHOOK_SECRET = 'crm.webhook_secret.%s';
    public const KEY_DEFAULT_DUE_DAYS = 'crm.default_due_days';
    public const KEY_DEFAULT_WALLET = 'crm.default_wallet_id';
    public const KEY_HANDLE_STAGE_CHANGED = 'crm.handle_stage_changed';

    public const MAX_DUE_DAYS = 3650;

    public function __construct(
        private SettingRepositoryInterface $settingRepository,
        private WalletRepositoryInterface $walletRepository,
        private SecretBox $secretBox,
    ) {
    }

    public function isEnabled(CrmProvider $provider): bool
    {
        return $this->rawGet(sprintf(self::KEY_ENABLED, $provider->value)) === '1';
    }

    public function setEnabled(CrmProvider $provider, bool $enabled): void
    {
        $this->put(sprintf(self::KEY_ENABLED, $provider->value), $enabled ? '1' : '0');
    }

    public function getWebhookSecret(CrmProvider $provider): ?string
    {
        return $this->readSecret(sprintf(self::KEY_WEBHOOK_SECRET, $provider->value));
    }

    public function hasWebhookSecret(CrmProvider $provider): bool
    {
        return $this->hasRawSecret(sprintf(self::KEY_WEBHOOK_SECRET, $provider->value));
    }

    public function setWebhookSecret(CrmProvider $provider, ?string $secret): void
    {
        $this->writeSecret(sprintf(self::KEY_WEBHOOK_SECRET, $provider->value), $secret);
    }

    public function generateWebhookSecret(CrmProvider $provider): string
    {
        $secret = base64_encode(random_bytes(24));
        $this->setWebhookSecret($provider, $secret);

        return $secret;
    }

    public function getDefaultDueDays(): int
    {
        $raw = $this->rawGet(self::KEY_DEFAULT_DUE_DAYS);
        if ($raw === null || trim($raw) === '') {
            return 0;
        }

        $days = (int) $raw;

        return $days >= 0 && $days <= self::MAX_DUE_DAYS ? $days : 0;
    }

    public function setDefaultDueDays(int $days): void
    {
        if ($days < 0 || $days > self::MAX_DUE_DAYS) {
            throw CrmInvalidSettingException::forDueDays($days);
        }

        $this->put(self::KEY_DEFAULT_DUE_DAYS, (string) $days);
    }

    public function getDefaultWalletId(): ?int
    {
        $raw = $this->rawGet(self::KEY_DEFAULT_WALLET);

        return $raw === null || trim($raw) === '' ? null : (int) $raw;
    }

    public function setDefaultWalletId(?int $walletId): void
    {
        if ($walletId !== null && $this->walletRepository->findById($walletId) === null) {
            throw CrmInvalidSettingException::forWalletId($walletId);
        }

        $this->put(self::KEY_DEFAULT_WALLET, $walletId === null ? null : (string) $walletId);
    }

    public function isStageChangeTrackingEnabled(): bool
    {
        return $this->rawGet(self::KEY_HANDLE_STAGE_CHANGED) === '1';
    }

    public function setStageChangeTrackingEnabled(bool $enabled): void
    {
        $this->put(self::KEY_HANDLE_STAGE_CHANGED, $enabled ? '1' : '0');
    }

    private function hasRawSecret(string $key): bool
    {
        $raw = $this->rawGet($key);

        return $raw !== null && trim($raw) !== '';
    }

    private function readSecret(string $key): ?string
    {
        $raw = $this->rawGet($key);
        if ($raw === null || trim($raw) === '') {
            return null;
        }

        $values = $this->secretBox->decrypt($raw);
        $value = $values['v'] ?? null;

        return is_string($value) && trim($value) !== '' ? $value : null;
    }

    private function writeSecret(string $key, ?string $value): void
    {
        if ($value === null || trim($value) === '') {
            $this->put($key, null);

            return;
        }

        $this->put($key, $this->secretBox->encrypt(['v' => trim($value)]));
    }

    private function rawGet(string $key): ?string
    {
        $setting = $this->settingRepository->findByKey($key);

        return $setting?->getValue();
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
