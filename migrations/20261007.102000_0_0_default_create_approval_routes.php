<?php

declare(strict_types=1);

use Cycle\Migrations\Migration;

/**
 * Этап N2 — маршруты согласования заявок.
 *
 * Таблица approval_routes: шаблон маршрута. condition — jsonb-условие
 * подбора (порог суммы, проект, категория), steps — jsonb-список шагов
 * [{order, role|userId, mode: all|any}]. Обе колонки хранятся текстом
 * (JSON-строка через JsonCodec), как payload в уведомлениях.
 */
class CreateApprovalRoutes extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('approval_routes')
            ->addColumn('id', 'primary', [
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('name', 'string', [
                'nullable' => false,
                'size' => 255,
                'default' => null,
            ])
            ->addColumn('condition', 'text', [
                'nullable' => true,
                'default' => null,
            ])
            ->addColumn('steps', 'text', [
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('is_active', 'boolean', [
                'nullable' => false,
                'default' => true,
            ])
            ->addColumn('created_at', 'datetime', [
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('updated_at', 'datetime', [
                'nullable' => true,
                'default' => null,
            ])
            ->addIndex(['is_active'], ['name' => 'approval_routes_index_is_active'])
            ->create();
    }

    public function down(): void
    {
        $this->table('approval_routes')->drop();
    }
}