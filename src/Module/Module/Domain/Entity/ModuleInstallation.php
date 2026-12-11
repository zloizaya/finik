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

namespace App\Module\Module\Domain\Entity;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use DateTimeImmutable;

#[Entity(table: 'module_installations')]
class ModuleInstallation
{
    public function __construct(
        #[Column(type: 'string(64)', primary: true)]
        private string $moduleKey,
        #[Column(type: 'string(191)')]
        private string $packageName,
        #[Column(type: 'string(64)', nullable: true)]
        private ?string $version = null,
        #[Column(type: 'string(128)', nullable: true)]
        private ?string $ref = null,
        #[Column(type: 'boolean')]
        private bool $enabled = true,
        #[Column(type: 'string(64)', nullable: true)]
        private ?string $manifestHash = null,
        #[Column(type: 'datetime')]
        private DateTimeImmutable $installedAt = new DateTimeImmutable(),
        #[Column(type: 'datetime', nullable: true)]
        private ?DateTimeImmutable $lastDeployedAt = null,
        #[Column(type: 'datetime')]
        private DateTimeImmutable $updatedAt = new DateTimeImmutable(),
    ) {
    }

    public function getModuleKey(): string
    {
        return $this->moduleKey;
    }

    public function getPackageName(): string
    {
        return $this->packageName;
    }

    public function getVersion(): ?string
    {
        return $this->version;
    }

    public function getRef(): ?string
    {
        return $this->ref;
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    public function getManifestHash(): ?string
    {
        return $this->manifestHash;
    }

    public function getInstalledAt(): DateTimeImmutable
    {
        return $this->installedAt;
    }

    public function getLastDeployedAt(): ?DateTimeImmutable
    {
        return $this->lastDeployedAt;
    }

    public function getUpdatedAt(): DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function markDeployed(?string $manifestHash = null): void
    {
        if ($manifestHash !== null) {
            $this->manifestHash = $manifestHash;
        }
        $this->lastDeployedAt = new DateTimeImmutable();
        $this->updatedAt = new DateTimeImmutable();
    }
}
