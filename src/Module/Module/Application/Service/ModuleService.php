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

namespace App\Module\Module\Application\Service;

use App\Module\Module\Domain\Exception\CoreModuleException;
use App\Module\Module\Domain\Exception\ModuleInUseException;
use App\Module\Module\Domain\Exception\ModuleNotFoundException;
use App\Module\Module\Domain\Entity\ModuleState;
use App\Module\Module\Domain\Repository\ModuleStateRepositoryInterface;
use App\Shared\Module\ModuleDefinition;
use App\Shared\Module\ModuleRegistryInterface;
use App\Shared\Module\ModuleStateInterface;
use App\Module\Audit\Domain\Enum\AuditAction;
use App\Module\Audit\Domain\Service\AuditServiceInterface;
use DateTimeImmutable;

/**
 * Runtime state of optional modules. A missing row means enabled.
 */
final readonly class ModuleService implements ModuleStateInterface
{
    public function __construct(
        private ModuleRegistryInterface $registry,
        private ModuleStateRepositoryInterface $repository,
        private AuditServiceInterface $audit,
    ) {
    }

    public function isEnabled(string $key): bool
    {
        $definition = $this->registry->get($key);
        if ($definition === null || $definition->core) {
            return true;
        }

        return $this->repository->findByKey($key)?->isEnabled() ?? true;
    }

    public function isRouteAllowed(?string $routeName): bool
    {
        if ($routeName === null) {
            return true;
        }

        $key = $this->registry->keyForRoute($routeName);

        return $key === null || $this->isEnabled($key);
    }

    public function getEnabled(): array
    {
        $states = $this->repository->findAll();
        $result = [];

        foreach ($this->registry->all() as $key => $definition) {
            $result[$key] = $definition->core || (($states[$key] ?? null)?->isEnabled() ?? true);
        }

        return $result;
    }

    public function setEnabled(string $key, bool $enabled, ?int $userId = null): ModuleDefinition
    {
        $definition = $this->registry->get($key);
        if ($definition === null) {
            throw ModuleNotFoundException::forKey($key);
        }

        if (!$enabled && $definition->core) {
            throw CoreModuleException::forKey($key);
        }

        if (!$enabled) {
            $this->assertNotRequiredByEnabledModule($key);
        }

        $state = $this->repository->findByKey($key);
        $oldValue = $state?->isEnabled() ?? true;

        if ($state === null) {
            $state = new ModuleState($key, $enabled, new DateTimeImmutable(), $userId);
        } else {
            $state->setEnabled($enabled, $userId);
        }

        $this->repository->save($state);

        if ($oldValue !== $enabled) {
            $this->audit->log(
                'module',
                $key,
                AuditAction::Update,
                $userId,
                ['enabled' => ['old' => $oldValue, 'new' => $enabled]],
            );
        }

        return $definition;
    }

    /**
     * Inserts state rows for all registry modules. Existing rows are preserved.
     *
     * @return int number of created rows
     */
    public function sync(): int
    {
        $states = $this->repository->findAll();
        $created = 0;

        foreach ($this->registry->keys() as $key) {
            if (isset($states[$key])) {
                continue;
            }

            $this->repository->save(new ModuleState($key, true, new DateTimeImmutable()));
            ++$created;
        }

        return $created;
    }

    private function assertNotRequiredByEnabledModule(string $key): void
    {
        $enabled = $this->getEnabled();

        foreach ($this->registry->all() as $moduleKey => $definition) {
            if ($moduleKey === $key || !($enabled[$moduleKey] ?? true)) {
                continue;
            }

            if (in_array($key, $definition->hardDeps, true)) {
                throw ModuleInUseException::forKey($key, $moduleKey);
            }
        }
    }
}
