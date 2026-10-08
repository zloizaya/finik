<?php

declare(strict_types=1);

use Cycle\Migrations\Migration;

/**
 * Этап N4 — Группа компаний: область доступа пользователей по юрлицам.
 *
 * user_legal_entity_access: «у пользователя есть доступ к юрлицу»,
 * unique (user_id, legal_entity_id), каскадное удаление строк при удалении
 * пользователя или юрлица.
 *
 * Семантика (как у объектных скоупов роли): строк НЕТ — ограничения нет
 * (полный доступ); строки есть — доступ только к перечисленным юрлицам.
 */
class CreateUserLegalEntityAccess extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('user_legal_entity_access')
            ->addColumn('id', 'primary', [
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('user_id', 'bigInteger', [
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('legal_entity_id', 'bigInteger', [
                'nullable' => false,
                'default' => null,
            ])
            ->addForeignKey(['user_id'], 'users', ['id'], [
                'name' => 'user_legal_entity_access_foreign_user_id',
                'delete' => 'CASCADE',
                'update' => 'CASCADE',
                'indexCreate' => true,
            ])
            ->addForeignKey(['legal_entity_id'], 'legal_entities', ['id'], [
                'name' => 'user_legal_entity_access_foreign_legal_entity_id',
                'delete' => 'CASCADE',
                'update' => 'CASCADE',
                'indexCreate' => true,
            ])
            ->addIndex(['user_id', 'legal_entity_id'], [
                'name' => 'u_user_legal_entity_access_user_entity',
                'unique' => true,
            ])
            ->create();
    }

    public function down(): void
    {
        $this->table('user_legal_entity_access')->drop();
    }
}
