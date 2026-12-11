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

namespace App\Module\Bizon365\Application\Service;

use App\Module\Bizon365\Domain\Entity\Bizon365Settings;
use App\Module\Bizon365\Domain\Repository\Bizon365SettingsRepositoryInterface;
use App\Module\Bizon365\Domain\Service\Bizon365SettingsServiceInterface;
use App\Shared\Security\SecretBox;
use DateTimeImmutable;

use function trim;

final readonly class Bizon365SettingsService implements Bizon365SettingsServiceInterface
{
    public function __construct(
        private Bizon365SettingsRepositoryInterface $settings,
        private SecretBox $secretBox,
    ) {
    }

    public function get(): Bizon365Settings
    {
        return $this->settings->find() ?? new Bizon365Settings();
    }

    public function isEnabled(): bool
    {
        return $this->get()->isEnabled();
    }

    public function setEnabled(bool $enabled): void
    {
        $settings = $this->get();
        $settings->changeEnabled($enabled);
        $this->settings->save($settings);
    }

    public function hasToken(): bool
    {
        $encrypted = $this->get()->getApiTokenEncrypted();

        return $encrypted !== null && trim($encrypted) !== '';
    }

    public function getToken(): ?string
    {
        $encrypted = $this->get()->getApiTokenEncrypted();
        if ($encrypted === null || trim($encrypted) === '') {
            return null;
        }

        $token = $this->secretBox->decrypt($encrypted)['v'] ?? '';

        return trim($token) === '' ? null : $token;
    }

    public function setToken(?string $token): void
    {
        $settings = $this->get();
        $token = $token === null ? '' : trim($token);
        $settings->changeApiTokenEncrypted(
            $token === '' ? null : $this->secretBox->encrypt(['v' => $token]),
        );
        $this->settings->save($settings);
    }

    public function getProjectId(): string
    {
        return $this->get()->getProjectId();
    }

    public function setProjectId(string $projectId): void
    {
        $settings = $this->get();
        $settings->changeProjectId(trim($projectId));
        $this->settings->save($settings);
    }

    public function saveConfiguration(?string $projectId, ?bool $enabled, ?string $token): void
    {
        $settings = $this->get();

        if ($projectId !== null) {
            $settings->changeProjectId(trim($projectId));
        }
        if ($enabled !== null) {
            $settings->changeEnabled($enabled);
        }
        if ($token !== null) {
            $token = trim($token);
            $settings->changeApiTokenEncrypted(
                $token === '' ? null : $this->secretBox->encrypt(['v' => $token]),
            );
        }

        $this->settings->save($settings);
    }

    public function getLastSyncAt(): ?DateTimeImmutable
    {
        return $this->get()->getLastSyncAt();
    }

    public function markSyncedAt(DateTimeImmutable $at): void
    {
        $settings = $this->get();
        $settings->markSyncedAt($at);
        $this->settings->save($settings);
    }
}
