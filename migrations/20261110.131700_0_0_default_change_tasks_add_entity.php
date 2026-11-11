<?php

declare(strict_types=1);

namespace App\Migration;

use Cycle\Migrations\Migration;

/**
 * Привязка задачи к сущности CRM (`deal` и т.п.).
 *
 * Полиморфная ссылка без FK: тип сущности ограничен сервисом.
 */
class OrmDefaultChangeTasksAddEntity extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('tasks')
            ->addColumn('entity_type', 'string', ['size' => 32, 'nullable' => true, 'default' => null])
            ->addColumn('entity_id', 'bigInteger', ['nullable' => true, 'default' => null])
            ->addIndex(['entity_type', 'entity_id'], ['name' => 'tasks_index_entity'])
            ->update();
    }

    public function down(): void
    {
        $this->table('tasks')
            ->dropIndex(['entity_type', 'entity_id'])
            ->dropColumn('entity_type')
            ->dropColumn('entity_id')
            ->update();
    }
}
