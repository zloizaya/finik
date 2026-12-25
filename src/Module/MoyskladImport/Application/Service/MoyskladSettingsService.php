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

namespace App\Module\MoyskladImport\Application\Service;

use App\Module\MoyskladImport\Domain\Exception\MoyskladConfigurationException;
use App\Module\Settings\Domain\Entity\Setting;
use App\Module\Settings\Domain\Repository\SettingRepositoryInterface;
use App\Shared\Domain\Network\UrlGuard;
use App\Shared\Security\MissingSecretBoxKeyException;
use App\Shared\Security\SecretBox;
use App\Shared\Security\SecretBoxCorruptedException;
use InvalidArgumentException;

use function getenv;
use function is_string;
use function rtrim;
use function trim;

final readonly class MoyskladSettingsService implements MoyskladSettingsServiceInterface
{
    public const KEY_TOKEN = 'moysklad.token';
    public const KEY_LOGIN = 'moysklad.login';
    public const KEY_PASSWORD = 'moysklad.password';
    public const KEY_BASE_URL = 'moysklad.base_url';
    public const DEFAULT_BASE_URL = 'https://api.moysklad.ru/api/remap/1.2';

    public function __construct(
        private SettingRepositoryInterface $settingRepository,
        private SecretBox $secretBox,
    ) {
    }

    public function getToken(): ?string
    {
        return $this->readSecretValue(self::KEY_TOKEN) ?? self::envValue('MOYSKLAD_TOKEN');
    }

    public function setToken(?string $token): void
    {
        $this->writeSecretValue(self::KEY_TOKEN, $token);
    }

    public function getLogin(): ?string
    {
        return self::nonEmpty($this->rawGet(self::KEY_LOGIN)) ?? self::envValue('MOYSKLAD_LOGIN');
    }

    public function setLogin(?string $login): void
    {
        $this->put(self::KEY_LOGIN, self::nonEmpty($login));
    }

    public function getPassword(): ?string
    {
        return $this->readSecretValue(self::KEY_PASSWORD) ?? self::envValue('MOYSKLAD_PASSWORD');
    }

    public function setPassword(?string $password): void
    {
        $this->writeSecretValue(self::KEY_PASSWORD, $password);
    }

    public function getBaseUrl(): string
    {
        $value = self::nonEmpty($this->rawGet(self::KEY_BASE_URL))
            ?? self::envValue('MOYSKLAD_BASE_URL')
            ?? self::DEFAULT_BASE_URL;

        return rtrim($value, '/');
    }

    public function setBaseUrl(?string $baseUrl): void
    {
        $value = self::nonEmpty($baseUrl);
        if ($value === null) {
            $this->put(self::KEY_BASE_URL, null);
            return;
        }

        $value = rtrim($value, '/');
        try {
            UrlGuard::assertSafeExternalUrl($value);
        } catch (InvalidArgumentException $e) {
            throw new MoyskladConfigurationException('Недопустимый URL МойСклад: ' . $e->getMessage(), 0, $e);
        }

        $this->put(self::KEY_BASE_URL, $value);
    }

    public function isConfigured(): bool
    {
        if ($this->getToken() !== null) {
            return true;
        }

        return $this->getLogin() !== null && $this->getPassword() !== null;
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

    private function readSecretValue(string $key): ?string
    {
        $raw = $this->rawGet($key);
        if ($raw === null || trim($raw) === '') {
            return null;
        }

        try {
            $values = $this->secretBox->decrypt($raw);
        } catch (MissingSecretBoxKeyException|SecretBoxCorruptedException $e) {
            throw new MoyskladConfigurationException(
                'Не удалось расшифровать секрет МойСклад: проверьте мастер-ключ шифрования.',
                0,
                $e,
            );
        }

        $value = $values['v'] ?? null;
        if (!is_string($value) || trim($value) === '') {
            return null;
        }

        return trim($value);
    }

    private function writeSecretValue(string $key, ?string $value): void
    {
        $normalized = self::nonEmpty($value);
        if ($normalized === null) {
            $this->put($key, null);
            return;
        }

        try {
            $encrypted = $this->secretBox->encrypt(['v' => $normalized]);
        } catch (MissingSecretBoxKeyException $e) {
            throw new MoyskladConfigurationException(
                'Не удалось зашифровать секрет МойСклад: проверьте мастер-ключ шифрования.',
                0,
                $e,
            );
        }

        $this->put($key, $encrypted);
    }

    private static function nonEmpty(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }

    private static function envValue(string $name): ?string
    {
        $value = $_ENV[$name] ?? $_SERVER[$name] ?? getenv($name);

        return is_string($value) ? self::nonEmpty($value) : null;
    }
}
