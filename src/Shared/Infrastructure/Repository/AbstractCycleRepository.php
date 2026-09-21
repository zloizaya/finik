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

namespace App\Shared\Infrastructure\Repository;

use Cycle\ORM\EntityManagerInterface;
use Cycle\ORM\ORMInterface;
use Cycle\ORM\Select\Repository as SelectRepository;
use RuntimeException;

/**
 * Базовый репозиторий для работы с сущностями через Cycle ORM.
 *
 * Инкапсулирует общую логику: получение Cycle-репозитория, сохранение, удаление.
 * Конкретные репозитории модулей наследуют этот класс и реализуют доменные контракты.
 */
abstract class AbstractCycleRepository
{
    public function __construct(
        private readonly ORMInterface $orm,
        private readonly EntityManagerInterface $entityManager,
    ) {}

    /**
     * FQCN сущности модуля, с которой работает репозиторий.
     *
     * @return class-string
     */
    abstract protected function entityClass(): string;

    protected function repository(): SelectRepository
    {
        $repository = $this->orm->getRepository($this->entityClass());

        if (!$repository instanceof SelectRepository) {
            throw new RuntimeException(
                'Expected ' . SelectRepository::class . ', got ' . $repository::class,
            );
        }

        return $repository;
    }

    protected function persist(object $entity): void
    {
        $this->entityManager->persist($entity)->run();
    }

    protected function deleteEntity(object $entity): void
    {
        $this->entityManager->delete($entity)->run();
    }
}