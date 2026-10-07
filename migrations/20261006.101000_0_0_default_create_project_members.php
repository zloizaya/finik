<?php

declare(strict_types=1);

use Cycle\Migrations\Migration;

/**
 * Этап N1 — Проекты: участники.
 *
 * project_members: роль в проекте (manager|member|viewer), unique (project_id, user_id).
 */
class CreateProjectMembers extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('project_members')
            ->addColumn('id', 'primary', [
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('project_id', 'bigInteger', [
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('user_id', 'bigInteger', [
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('role', 'string', [
                'nullable' => false,
                'size' => 16,
                'default' => 'member',
            ])
            ->addForeignKey(['project_id'], 'projects', ['id'], [
                'name' => 'project_members_foreign_project_id',
                'delete' => 'CASCADE',
                'update' => 'CASCADE',
                'indexCreate' => true,
            ])
            ->addForeignKey(['user_id'], 'users', ['id'], [
                'name' => 'project_members_foreign_user_id',
                'delete' => 'CASCADE',
                'update' => 'CASCADE',
                'indexCreate' => true,
            ])
            ->addIndex(['project_id', 'user_id'], ['name' => 'u_project_members_project_user', 'unique' => true])
            ->create();
    }

    public function down(): void
    {
        $this->table('project_members')->drop();
    }
}