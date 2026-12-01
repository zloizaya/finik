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

namespace App\Module\CrmAutomation\Application\Service;

use App\Module\CrmAutomation\Domain\Entity\CrmAutomationActionType;
use App\Module\CrmAutomation\Domain\Repository\CrmAutomationActionTypeRepositoryInterface;
use App\Module\CrmAutomation\Domain\Service\ActionTypeRegistryInterface;
use App\Module\CrmAutomation\Domain\Service\ActionTypeSyncServiceInterface;
use App\Module\CrmAutomation\Domain\ValueObject\ActionTypeSyncResult;

/**
 * Идемпотентная синхронизация справочника действий с кодовым реестром.
 *
 * Повторный запуск не создаёт дублей: существующие строки обновляются только
 * при изменении label/schema/isEnabled. Используется консольной командой и
 * `POST /crm/automation/sync`.
 */
final readonly class CrmAutomationActionTypeSyncService implements ActionTypeSyncServiceInterface
{
    public function __construct(
        private ActionTypeRegistryInterface $registry,
        private CrmAutomationActionTypeRepositoryInterface $repository,
    ) {}

    public function sync(): ActionTypeSyncResult
    {
        $created = 0;
        $updated = 0;
        $unchanged = 0;

        foreach ($this->registry->all() as $definition) {
            $existing = $this->repository->findByCode($definition->code);

            if ($existing === null) {
                $this->repository->save(new CrmAutomationActionType(
                    $definition->code,
                    $definition->label,
                    $definition->paramsSchema,
                    $definition->isEnabled,
                ));
                ++$created;

                continue;
            }

            if (
                $existing->getLabel() === $definition->label
                && $existing->getParamsSchema() == $definition->paramsSchema
                && $existing->isEnabled() === $definition->isEnabled
            ) {
                ++$unchanged;

                continue;
            }

            $existing->update($definition->label, $definition->paramsSchema, $definition->isEnabled);
            $this->repository->save($existing);
            ++$updated;
        }

        return new ActionTypeSyncResult($created, $updated, $unchanged);
    }
}
