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

namespace App\Module\Job\Application\Handler;

use App\Module\Job\Domain\Enum\JobType;
use App\Module\Job\Domain\Exception\JobHandlerNotFoundException;
use App\Module\Job\Domain\Service\JobHandlerInterface;
use App\Shared\Module\ModuleStateInterface;
use App\Shared\Module\RequiresModule;
use ReflectionClass;

/**
 * Реестр обработчиков очереди: сопоставление `JobType` → обработчик.
 *
 * Набор обработчиков передаётся из DI (см. `config/common/di/job.php`), чтобы
 * модуль не зависел от конкретных сервисов других модулей.
 */
final class JobHandlerRegistry
{
    /**
     * @var array<string, JobHandlerInterface>
     */
    private array $handlers = [];

    /**
     * @var array<string, string|null>
     */
    private array $moduleKeys = [];

    /**
     * @param iterable<JobHandlerInterface> $handlers
     */
    public function __construct(
        iterable $handlers,
        private readonly ModuleStateInterface $modules,
    ) {
        $byType = [];

        foreach ($handlers as $handler) {
            $type = $handler->getType()->value;
            $byType[$type] = $handler;
            $this->moduleKeys[$type] = $this->resolveModuleKey($handler);
        }

        $this->handlers = $byType;
    }

    public function has(JobType $type): bool
    {
        return isset($this->handlers[$type->value]);
    }

    /**
     * Выключенный модуль не должен выполнять свои фоновые задачи.
     */
    public function isEnabled(JobType $type): bool
    {
        $moduleKey = $this->moduleKeys[$type->value] ?? null;

        return $moduleKey === null || $this->modules->isEnabled($moduleKey);
    }

    /**
     * @throws JobHandlerNotFoundException
     */
    public function get(JobType $type): JobHandlerInterface
    {
        return $this->handlers[$type->value] ?? throw new JobHandlerNotFoundException($type->value);
    }

    private function resolveModuleKey(JobHandlerInterface $handler): ?string
    {
        $attributes = (new ReflectionClass($handler))->getAttributes(RequiresModule::class);
        if ($attributes === []) {
            return null;
        }

        return $attributes[0]->newInstance()->moduleKey;
    }
}
