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
use App\Module\Uis\Domain\Repository\UisSettingsRepositoryInterface;
use App\Shared\Security\SecretBox;
use Throwable;

use function base64_encode;
use function random_bytes;
use function rtrim;
use function strtr;
use function trim;

final readonly class UisSettingsService implements UisSettingsServiceInterface
{
    public function __construct(
        private UisSettingsRepositoryInterface $settings,
        private SecretBox $secretBox,
    ) {
    }

    public function get(): UisSettings
    {
        return $this->settings->find() ?? new UisSettings();
    }

    public function save(UisSettings $settings): void
    {
        $this->settings->save($settings);
    }

    public function isEnabled(): bool
    {
        return $this->get()->isEnabled();
    }

    public function getApiEndpoint(): string
    {
        return $this->get()->getApiEndpoint();
    }

    public function hasToken(): bool
    {
        return trim((string) $this->get()->getAccessTokenEncrypted()) !== '';
    }

    public function getToken(): ?string
    {
        $encrypted = $this->get()->getAccessTokenEncrypted();
        if ($encrypted === null || trim($encrypted) === '') {
            return null;
        }

        try {
            $decrypted = $this->secretBox->decrypt($encrypted);
        } catch (Throwable) {
            return null;
        }

        $token = trim($decrypted['v'] ?? '');

        return $token === '' ? null : $token;
    }

    public function setToken(?string $token): void
    {
        $settings = $this->get();
        $token = $token === null ? null : trim($token);
        $settings->changeAccessTokenEncrypted(
            $token === null || $token === '' ? null : $this->secretBox->encrypt(['v' => $token]),
        );
        $this->save($settings);
    }

    public function getWebhookSecret(): ?string
    {
        $encrypted = $this->get()->getWebhookSecret();
        if ($encrypted === null || trim($encrypted) === '') {
            return null;
        }

        try {
            $decrypted = $this->secretBox->decrypt($encrypted);
            $secret = trim($decrypted['v'] ?? '');
        } catch (Throwable) {
            return null;
        }

        return $secret === '' ? null : $secret;
    }

    public function ensureWebhookSecret(): string
    {
        $existing = $this->getWebhookSecret();
        if ($existing !== null) {
            return $existing;
        }

        $secret = rtrim(strtr(base64_encode(random_bytes(24)), '+/', '-_'), '=');
        $settings = $this->get();
        $settings->changeWebhookSecret($this->secretBox->encrypt(['v' => $secret]));
        $this->save($settings);

        return $secret;
    }

    public function getEmployeeMap(): array
    {
        return $this->get()->getEmployeeMap();
    }

    public function setEmployeeMap(array $map): void
    {
        $settings = $this->get();
        $settings->changeEmployeeMap($map);
        $this->save($settings);
    }

    public function getEmployeeExtension(int $userId): ?string
    {
        return $this->get()->getEmployeeExtension($userId);
    }

    public function findUserIdByExtension(string $extension): ?int
    {
        return $this->get()->findUserIdByExtension($extension);
    }
}
