<?php

declare(strict_types=1);

namespace App\Migration;

use Cycle\Migrations\Migration;

class OrmDefaultCreateTasks extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('tasks')
            ->addColumn('id', 'primary', ['nullable' => false])
            ->addColumn('title', 'string', ['size' => 255, 'nullable' => false])
            ->addColumn('description', 'text', ['nullable' => true, 'default' => null])
            ->addColumn('status', 'string', ['size' => 16, 'nullable' => false, 'default' => 'todo'])
            ->addColumn('priority', 'string', ['size' => 16, 'nullable' => false, 'default' => 'normal'])
            ->addColumn('due_date', 'date', ['nullable' => true, 'default' => null])
            ->addColumn('completed_at', 'datetime', ['nullable' => true, 'default' => null])
            ->addColumn('assignee_id', 'bigInteger', ['nullable' => true, 'default' => null])
            ->addColumn('author_id', 'bigInteger', ['nullable' => true, 'default' => null])
            ->addColumn('project_id', 'bigInteger', ['nullable' => true, 'default' => null])
            ->addColumn('counterparty_id', 'bigInteger', ['nullable' => true, 'default' => null])
            ->addColumn('document_id', 'bigInteger', ['nullable' => true, 'default' => null])
            ->addColumn('legal_entity_id', 'bigInteger', ['nullable' => true, 'default' => null])
            ->addColumn('board_position', 'integer', ['nullable' => false, 'default' => 0])
            ->addColumn('created_at', 'datetime', ['nullable' => false])
            ->addColumn('updated_at', 'datetime', ['nullable' => true, 'default' => null])
            ->addColumn('deleted_at', 'datetime', ['nullable' => true, 'default' => null])
            ->addIndex(['status', 'due_date'], ['name' => 'tasks_index_status_due'])
            ->addIndex(['assignee_id', 'status'], ['name' => 'tasks_index_assignee_status'])
            ->addIndex(['project_id'], ['name' => 'tasks_index_project_id'])
            ->addIndex(['counterparty_id'], ['name' => 'tasks_index_counterparty_id'])
            ->addIndex(['document_id'], ['name' => 'tasks_index_document_id'])
            ->addIndex(['status', 'board_position'], ['name' => 'tasks_index_status_position'])
            ->addForeignKey(['assignee_id'], 'users', ['id'], ['name' => 'tasks_fk_assignee', 'delete' => 'SET NULL', 'update' => 'CASCADE'])
            ->addForeignKey(['author_id'], 'users', ['id'], ['name' => 'tasks_fk_author', 'delete' => 'SET NULL', 'update' => 'CASCADE'])
            ->addForeignKey(['project_id'], 'projects', ['id'], ['name' => 'tasks_fk_project', 'delete' => 'SET NULL', 'update' => 'CASCADE'])
            ->addForeignKey(['counterparty_id'], 'counterparties', ['id'], ['name' => 'tasks_fk_counterparty', 'delete' => 'SET NULL', 'update' => 'CASCADE'])
            ->addForeignKey(['document_id'], 'documents', ['id'], ['name' => 'tasks_fk_document', 'delete' => 'SET NULL', 'update' => 'CASCADE'])
            ->addForeignKey(['legal_entity_id'], 'legal_entities', ['id'], ['name' => 'tasks_fk_legal_entity', 'delete' => 'SET NULL', 'update' => 'CASCADE'])
            ->create();
    }

    public function down(): void
    {
        $this->table('tasks')->drop()->delete();
    }
}
