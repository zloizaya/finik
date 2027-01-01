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

namespace App\Module\DaData\Application\Service;

use App\Module\DaData\Domain\Exception\DaDataApiException;
use App\Module\DaData\Domain\Exception\DaDataNotConfiguredException;
use App\Module\DaData\Domain\Service\DaDataSettingsServiceInterface;
use App\Module\Settings\Domain\Entity\Setting;
use App\Module\Settings\Domain\Repository\SettingRepositoryInterface;
use App\Shared\Domain\Network\UrlGuard;
use App\Shared\Security\MissingSecretBoxKeyException;
use App\Shared\Security\SecretBox;
use App\Shared\Security\SecretBoxCorruptedException;
use InvalidArgumentException;

use function is_string;
use function rtrim;
use function trim;

/**
 * Настройки интеграции DaData поверх таблицы `settings`.
 *
 * Ключи динамические: отсутствие строки означает дефолт. Секреты (API-ключ и
 * secret) хранятся в SecretBox и никогда не отдаются в API — только признак
 * наличия. Мастер-ключ — общий CREDENTIALS_MASTER_KEY (deprecated fallback
 * BANK_CREDENTIALS_MASTER_KEY, исторический fallback APP_MASTER_KEY; см. DI SecretBox).
 */
final readonly class DaDataSettingsService implements DaDataSettingsServiceInterface
{
    public const KEY_ENABLED = 'dadata.enabled';
    public const KEY_API_KEY = 'dadata.api_key';
    public const KEY_SECRET = 'dadata.secret';
    public const KEY_SUGGESTIONS_URL = 'dadata.suggestions_url';
    public const KEY_CLEANER_URL = 'dadata.cleaner_url';

    public const DEFAULT_SUGGESTIONS_URL = 'https://suggestions.dadata.ru/suggestions/api/4_1/rs';
    public const DEFAULT_CLEANER_URL = 'https://cleaner.dadata.ru/api/v1/clean';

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
        return $this->hasSecretValue(self::KEY_API_KEY);
    }

    public function getApiKey(): string
    {
        return $this->readSecretValue(self::KEY_API_KEY) ?? throw DaDataNotConfiguredException::forApiKey();
    }

    public function setApiKey(?string $apiKey): void
    {
        $this->writeSecretValue(self::KEY_API_KEY, $apiKey);
    }

    public function hasSecret(): bool
    {
        return $this->hasSecretValue(self::KEY_SECRET);
    }

    public function getSecret(): string
    {
        return $this->readSecretValue(self::KEY_SECRET) ?? throw DaDataNotConfiguredException::forSecret();
    }

    public function setSecret(?string $secret): void
    {
        $this->writeSecretValue(self::KEY_SECRET, $secret);
    }

    public function getSuggestionsUrl(): string
    {
        return rtrim($this->rawGet(self::KEY_SUGGESTIONS_URL) ?? self::DEFAULT_SUGGESTIONS_URL, '/');
    }

    public function setSuggestionsUrl(?string $url): void
    {
        $this->putUrl(self::KEY_SUGGESTIONS_URL, $url);
    }

    public function getCleanerUrl(): string
    {
        return rtrim($this->rawGet(self::KEY_CLEANER_URL) ?? self::DEFAULT_CLEANER_URL, '/');
    }

    public function setCleanerUrl(?string $url): void
    {
        $this->putUrl(self::KEY_CLEANER_URL, $url);
    }

    public function isConfigured(): bool
    {
        // Для подсказок и обогащения контрагентов нужен только API-ключ;
        // Secret требуется отдельно только методам cleaner.
        return $this->hasApiKey();
    }

    private function hasSecretValue(string $key): bool
    {
        $raw = $this->rawGet($key);

        return $raw !== null && trim($raw) !== '';
    }

    private function readSecretValue(string $key): ?string
    {
        $raw = $this->rawGet($key);
        if ($raw === null || trim($raw) === '') {
            return null;
        }

        try {
            $values = $this->secretBox->decrypt($raw);
        } catch (MissingSecretBoxKeyException | SecretBoxCorruptedException) {
            throw DaDataNotConfiguredException::forMasterKey();
        }

        $value = $values['v'] ?? null;

        return is_string($value) && trim($value) !== '' ? $value : null;
    }

    private function writeSecretValue(string $key, ?string $value): void
    {
        if ($value === null || trim($value) === '') {
            $this->put($key, null);

            return;
        }

        $this->put($key, $this->secretBox->encrypt(['v' => trim($value)]));
    }

    private function putUrl(string $key, ?string $url): void
    {
        if ($url === null || trim($url) === '') {
            $this->put($key, null);

            return;
        }

        $url = rtrim(trim($url), '/');
        try {
            UrlGuard::assertSafeExternalUrl($url);
        } catch (InvalidArgumentException) {
            throw DaDataApiException::forUnsafeUrl();
        }

        $this->put($key, $url);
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
