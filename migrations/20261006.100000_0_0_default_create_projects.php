<?php

declare(strict_types=1);

use Cycle\Migrations\Migration;

/**
 * Этап N1 — Проекты.
 *
 * Таблица projects: сквозная проектная аналитика. name unique, code nullable
 * unique, soft delete через deleted_at. FK на counterparties (customer_id)
 * и users (responsible_user_id) — SET NULL.
 */
class CreateProjects extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('projects')
            ->addColumn('id', 'primary', [
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('name', 'string', [
                'nullable' => false,
                'size' => 255,
                'default' => null,
            ])
            ->addColumn('code', 'string', [
                'nullable' => true,
                'size' => 64,
                'default' => null,
            ])
            ->addColumn('status', 'string', [
                'nullable' => false,
                'size' => 20,
                'default' => 'active',
            ])
            ->addColumn('starts_at', 'date', [
                'nullable' => true,
                'default' => null,
            ])
            ->addColumn('ends_at', 'date', [
                'nullable' => true,
                'default' => null,
            ])
            ->addColumn('budget_amount', 'bigInteger', [
                'nullable' => true,
                'default' => null,
            ])
            ->addColumn('currency', 'string', [
                'nullable' => false,
                'size' => 3,
                'default' => 'RUB',
            ])
            ->addColumn('customer_id', 'bigInteger', [
                'nullable' => true,
                'default' => null,
            ])
            ->addColumn('responsible_user_id', 'bigInteger', [
                'nullable' => true,
                'default' => null,
            ])
            ->addColumn('description', 'text', [
                'nullable' => true,
                'default' => null,
            ])
            ->addColumn('created_at', 'datetime', [
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('updated_at', 'datetime', [
                'nullable' => true,
                'default' => null,
            ])
            ->addColumn('deleted_at', 'datetime', [
                'nullable' => true,
                'default' => null,
            ])
            ->addIndex(['name'], ['name' => 'u_projects_name', 'unique' => true])
            ->addIndex(['code'], ['name' => 'u_projects_code', 'unique' => true])
            ->addIndex(['status'], ['name' => 'projects_index_status'])
            ->addForeignKey(['customer_id'], 'counterparties', ['id'], [
                'name' => 'projects_foreign_customer_id',
                'delete' => 'SET NULL',
                'update' => 'CASCADE',
                'indexCreate' => true,
            ])
            ->addForeignKey(['responsible_user_id'], 'users', ['id'], [
                'name' => 'projects_foreign_responsible_user_id',
                'delete' => 'SET NULL',
                'update' => 'CASCADE',
                'indexCreate' => true,
            ])
            ->create();
    }

    public function down(): void
    {
        $this->table('projects')->drop();
    }
}