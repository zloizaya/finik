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

use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use Cycle\ORM\EntityManagerInterface;
use Cycle\ORM\ORMInterface;
use Cycle\ORM\Select;
use Cycle\ORM\Select\Repository as SelectRepository;
use RuntimeException;

use function iterator_to_array;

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
        return $this->repositoryFor($this->entityClass());
    }

    /**
     * Репозиторий другой сущности того же ORM (например, для связанной
     * таблицы в составном репозитории).
     *
     * @param class-string $entityClass
     */
    protected function repositoryFor(string $entityClass): SelectRepository
    {
        $repository = $this->orm->getRepository($entityClass);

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

    /**
     * Сохраняет набор сущностей одной транзакцией: сначала ставит все в
     * очередь, затем один `run()`. Для пакетной вставки (например, отпечатки
     * строк импорта) это на порядок дешевле, чем `persist()` в цикле.
     *
     * @param iterable<object> $entities
     */
    protected function persistAll(iterable $entities): void
    {
        $manager = $this->entityManager;
        $queued = false;

        foreach ($entities as $entity) {
            $manager = $manager->persist($entity);
            $queued = true;
        }

        if ($queued) {
            $manager->run();
        }
    }

    protected function deleteEntity(object $entity): void
    {
        $this->entityManager->delete($entity)->run();
    }

    /**
     * Считает общее количество строк выборки и возвращает срез страницы.
     *
     * COUNT выполняется до применения LIMIT/OFFSET, иначе `total` отражал бы
     * размер страницы, а не выборки. Пустой `$order` оставляет порядок БД —
     * для списков всегда передавай явную сортировку (см. правило репозиториев).
     *
     * @template T of object
     * @param Select<T> $select
     * @param array<non-empty-string, 'ASC'|'DESC'> $order
     * @return PaginatedResult<T>
     */
    protected function paginate(Select $select, array $order, PaginationParams $params): PaginatedResult
    {
        $total = $select->count();

        if ($total === 0) {
            /** @var PaginatedResult<T> $empty */
            $empty = PaginatedResult::empty($params->page, $params->perPage);

            return $empty;
        }

        foreach ($order as $column => $direction) {
            $select->orderBy($column, $direction);
        }

        $select->limit($params->perPage)->offset($params->offset());

        /** @var list<T> $items */
        $items = iterator_to_array($select->fetchAll(), false);

        return new PaginatedResult($items, $total, $params->page, $params->perPage);
    }
}