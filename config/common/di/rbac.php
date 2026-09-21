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

use Cycle\Database\DatabaseInterface;
use Cycle\Database\DatabaseProviderInterface;
use Yiisoft\Rbac\Cycle\AssignmentsStorage;
use Yiisoft\Rbac\Cycle\ItemsStorage;
use Yiisoft\Rbac\Cycle\TransactionalManagerDecorator;
use Yiisoft\Rbac\ItemsStorageInterface;
use Yiisoft\Rbac\Manager;
use Yiisoft\Rbac\ManagerInterface;

return [
    DatabaseInterface::class => static fn(DatabaseProviderInterface $provider): DatabaseInterface => $provider->database('default'),
    ItemsStorage::class => static fn(DatabaseInterface $database): ItemsStorage => new ItemsStorage($database),
    ItemsStorageInterface::class => static fn(DatabaseInterface $database): ItemsStorageInterface => new ItemsStorage($database),
    AssignmentsStorage::class => static fn(DatabaseInterface $database): AssignmentsStorage => new AssignmentsStorage($database),
    ManagerInterface::class => static fn(ItemsStorage $items, AssignmentsStorage $assignments, DatabaseInterface $database): ManagerInterface => new TransactionalManagerDecorator(
        new Manager(itemsStorage: $items, assignmentsStorage: $assignments),
        $database,
    ),
];