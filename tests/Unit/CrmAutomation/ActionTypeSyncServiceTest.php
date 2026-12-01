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

namespace App\Tests\Unit\CrmAutomation;

use App\Module\CrmAutomation\Application\Service\CrmAutomationActionTypeRegistry;
use App\Module\CrmAutomation\Application\Service\CrmAutomationActionTypeSyncService;
use App\Module\CrmAutomation\Domain\Entity\CrmAutomationActionType;
use App\Module\CrmAutomation\Domain\Repository\CrmAutomationActionTypeRepositoryInterface;
use Codeception\Test\Unit;

/**
 * Идемпотентная синхронизация справочника действий.
 */
final class ActionTypeSyncServiceTest extends Unit
{
    public function testFirstSyncCreatesAllTypesAndSecondIsIdempotent(): void
    {
        $repository = new InMemoryActionTypeRepository();
        $service = new CrmAutomationActionTypeSyncService(
            new CrmAutomationActionTypeRegistry(),
            $repository,
        );

        $first = $service->sync();
        self::assertSame(18, $first->created);
        self::assertSame(0, $first->updated);
        self::assertSame(0, $first->unchanged);
        self::assertCount(18, $repository->findAll());

        $second = $service->sync();
        self::assertSame(0, $second->created);
        self::assertSame(0, $second->updated);
        self::assertSame(18, $second->unchanged);
        self::assertCount(18, $repository->findAll());
    }

    public function testChangedMetadataIsUpdatedInPlace(): void
    {
        $repository = new InMemoryActionTypeRepository();
        $service = new CrmAutomationActionTypeSyncService(
            new CrmAutomationActionTypeRegistry(),
            $repository,
        );

        $service->sync();

        $existing = $repository->findByCode('set_field');
        self::assertNotNull($existing);
        $existing->update('Устаревшая подпись', ['type' => 'object'], false);

        $result = $service->sync();

        self::assertSame(0, $result->created);
        self::assertSame(1, $result->updated);
        self::assertSame(17, $result->unchanged);
        self::assertSame('Установить поле', $repository->findByCode('set_field')?->getLabel());
        self::assertTrue($repository->findByCode('set_field')?->isEnabled());
    }
}

/**
 * Простая in-memory реализация без БД: проверяет логику sync, а не Cycle.
 */
final class InMemoryActionTypeRepository implements CrmAutomationActionTypeRepositoryInterface
{
    /**
     * @var array<string, CrmAutomationActionType>
     */
    private array $items = [];

    public function findByCode(string $code): ?CrmAutomationActionType
    {
        return $this->items[$code] ?? null;
    }

    /**
     * @return list<CrmAutomationActionType>
     */
    public function findAll(?bool $isEnabled = null): array
    {
        $items = [];
        foreach ($this->items as $item) {
            if ($isEnabled !== null && $item->isEnabled() !== $isEnabled) {
                continue;
            }
            $items[] = $item;
        }

        return $items;
    }

    public function save(CrmAutomationActionType $actionType): void
    {
        $this->items[$actionType->getCode()] = $actionType;
    }
}
