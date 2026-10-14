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

namespace App\Module\PaymentExecution\Application\Service;

use App\Module\PaymentExecution\Domain\Service\BankWebhookSecretServiceInterface;
use App\Module\Settings\Domain\Entity\Setting;
use App\Module\Settings\Domain\Repository\SettingRepositoryInterface;
use App\Shared\Security\SecretBox;
use RuntimeException;

use function bin2hex;
use function is_string;
use function random_bytes;
use function sprintf;
use function trim;

/**
 * Секрет webhook'а банка хранится зашифрованным SecretBox в общей таблице
 * `settings` (ключ `bank.webhook_secret.{provider}`) — как у ботов (P6).
 * Ключ динамический (не из enum SettingKey), поэтому работа идёт напрямую
 * через репозиторий настроек, минуя SettingsService.
 */
final class BankWebhookSecretService implements BankWebhookSecretServiceInterface
{
    private const KEY_TEMPLATE = 'bank.webhook_secret.%s';

    public function __construct(
        private readonly SettingRepositoryInterface $settingRepository,
        private readonly SecretBox $secretBox,
    ) {
    }

    public function generate(string $provider, ?string $secret = null): string
    {
        $value = $secret !== null && trim($secret) !== ''
            ? trim($secret)
            : bin2hex(random_bytes(16));

        $key = sprintf(self::KEY_TEMPLATE, $provider);
        $encrypted = $this->secretBox->encrypt(['secret' => $value]);
        $setting = $this->settingRepository->findByKey($key);

        if ($setting === null) {
            $this->settingRepository->save(new Setting($key, $encrypted));
        } else {
            $setting->changeValue($encrypted);
            $this->settingRepository->save($setting);
        }

        return $value;
    }

    public function reveal(string $provider): ?string
    {
        $key = sprintf(self::KEY_TEMPLATE, $provider);
        $setting = $this->settingRepository->findByKey($key);
        if ($setting === null) {
            return null;
        }

        $encrypted = $setting->getValue();
        if ($encrypted === '') {
            return null;
        }

        try {
            $payload = $this->secretBox->decrypt($encrypted);
        } catch (RuntimeException) {
            return null;
        }

        $secret = $payload['secret'] ?? null;

        return is_string($secret) && $secret !== '' ? $secret : null;
    }

    public function clear(string $provider): void
    {
        $key = sprintf(self::KEY_TEMPLATE, $provider);
        $setting = $this->settingRepository->findByKey($key);
        if ($setting !== null) {
            $this->settingRepository->delete($setting);
        }
    }
}
