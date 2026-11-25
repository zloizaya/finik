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

namespace App\Module\Settings\Application\Service;

use App\Module\Settings\Domain\Exception\DatabasePurgeException;
use App\Module\Settings\Domain\Service\DatabasePurgeResult;
use App\Module\Settings\Domain\Service\DatabasePurgeServiceInterface;
use Cycle\Database\Database;
use Cycle\Database\DatabaseInterface;
use Cycle\Database\Schema\AbstractTable;
use Cycle\Database\Schema\Reflector;

use function array_reverse;
use function count;
use function in_array;
use function str_starts_with;
use function strlen;
use function strrpos;
use function substr;
use function trim;

/**
 * Полная очистка базы данных.
 *
 * Таблицы удаляются через DBAL query builder в порядке, обратном зависимостям
 * внешних ключей. Это техническая операция обслуживания, а не бизнес-запрос,
 * поэтому здесь допустим прямой доступ к DatabaseInterface.
 */
final class DatabasePurgeService implements DatabasePurgeServiceInterface
{
    /**
     * Служебные таблицы, которые нельзя очищать: миграции и определения RBAC.
     */
    private const PRESERVED_TABLES = [
        'migration',
        'yii_rbac_item',
        'yii_rbac_item_child',
    ];

    /**
     * Таблицы, которые очищаются отдельно по особым правилам.
     */
    private const SPECIAL_TABLES = [
        'users',
        'yii_rbac_assignment',
        'rbac_role_object_scope',
    ];

    public function __construct(
        private readonly DatabaseInterface $database,
    ) {
    }

    public function purge(string $confirmation): DatabasePurgeResult
    {
        if (trim($confirmation) !== self::CONFIRMATION_PHRASE) {
            throw DatabasePurgeException::invalidConfirmation();
        }

        /** @var Database $database */
        $database = $this->database;

        return $database->transaction(function () use ($database): DatabasePurgeResult {
            $admin = $this->findFirstAdmin($database);
            if ($admin === null) {
                throw DatabasePurgeException::adminNotFound();
            }

            [$tableNames, $schemas] = $this->businessTables($database);

            $reflector = new Reflector();
            foreach ($schemas as $schema) {
                $reflector->addTable($schema);
            }

            /** @var list<AbstractTable> $sorted */
            $sorted = $reflector->sortedTables();

            $deletedRows = 0;
            foreach (array_reverse($sorted) as $schema) {
                $table = $tableNames[$schema->getFullName()] ?? null;
                if ($table === null) {
                    continue;
                }

                $deletedRows += $database->delete($table)->run();
            }

            $deletedUsers = $database->delete('users')
                ->where('id', '!=', $admin['id'])
                ->run();

            $database->delete('yii_rbac_assignment')
                ->where('user_id', '!=', (string) $admin['id'])
                ->run();
            $database->delete('rbac_role_object_scope')->run();

            return new DatabasePurgeResult(
                $admin['id'],
                $admin['email'],
                $admin['name'],
                $deletedRows,
                $deletedUsers,
                count($schemas),
            );
        });
    }

    /**
     * @return array{
     *     0: array<string, string>,
     *     1: list<AbstractTable>
     * }
     */
    private function businessTables(Database $database): array
    {
        $tableNames = [];
        $schemas = [];

        foreach ($database->getSchemas() as $schema) {
            $name = $this->normalizeTableName($database, $schema);
            if (in_array($name, self::PRESERVED_TABLES, true)) {
                continue;
            }
            if (in_array($name, self::SPECIAL_TABLES, true)) {
                continue;
            }

            $tableNames[$schema->getFullName()] = $name;
            $schemas[] = $schema;
        }

        return [$tableNames, $schemas];
    }

    /**
     * Убирает префикс БД и имя схемы из полного имени таблицы.
     */
    private function normalizeTableName(DatabaseInterface $database, AbstractTable $schema): string
    {
        $name = $schema->getName();

        $dotPosition = strrpos($name, '.');
        if ($dotPosition !== false) {
            $name = substr($name, $dotPosition + 1);
        }

        $prefix = $database->getPrefix();
        if ($prefix !== '' && str_starts_with($name, $prefix)) {
            $name = substr($name, strlen($prefix));
        }

        return $name;
    }

    /**
     * @return array{id: int, email: string, name: string|null}|null
     */
    private function findFirstAdmin(Database $database): ?array
    {
        /** @var list<array{user_id: int|string}> $assignments */
        $assignments = $database->select('user_id')
            ->from('yii_rbac_assignment')
            ->where('item_name', 'admin')
            ->fetchAll();

        $adminId = null;
        foreach ($assignments as $assignment) {
            $id = (int) ($assignment['user_id'] ?? 0);
            if ($id <= 0) {
                continue;
            }
            if ($adminId === null || $id < $adminId) {
                $adminId = $id;
            }
        }

        if ($adminId === null) {
            return null;
        }

        /** @var list<array{id: int|string, email: string, first_name: string|null, last_name: string|null}> $rows */
        $rows = $database->select(['id', 'email', 'first_name', 'last_name'])
            ->from('users')
            ->where('id', $adminId)
            ->limit(1)
            ->fetchAll();

        $user = $rows[0] ?? null;
        if ($user === null) {
            return null;
        }

        $name = trim(
            ($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? ''),
        );

        return [
            'id' => $adminId,
            'email' => $user['email'] ?? '',
            'name' => $name === '' ? null : $name,
        ];
    }
}
