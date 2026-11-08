<?php

declare(strict_types=1);

namespace App\Migration;

use Cycle\Migrations\Migration;

class OrmDefaultAddDepartments extends Migration
{
    protected const DATABASE = 'default';

    /** @var list<string> */
    private const ENTITY_TABLES = [
        'transactions',
        'budget',
        'contracts',
        'invoices',
        'fixed_assets',
        'scheduled_payments',
        'employees',
    ];

    public function up(): void
    {
        $this->table('departments')
            ->addColumn('id', 'primary', ['nullable' => false])
            ->addColumn('name', 'string', ['size' => 150, 'nullable' => false])
            ->addColumn('code', 'string', ['size' => 32, 'nullable' => true, 'default' => null])
            ->addColumn('legal_entity_id', 'bigInteger', ['nullable' => true, 'default' => null])
            ->addColumn('parent_id', 'bigInteger', ['nullable' => true, 'default' => null])
            ->addColumn('responsible_user_id', 'bigInteger', ['nullable' => true, 'default' => null])
            ->addColumn('is_active', 'boolean', ['nullable' => false, 'default' => true])
            ->addColumn('description', 'text', ['nullable' => true, 'default' => null])
            ->addColumn('created_at', 'datetime', ['nullable' => false])
            ->addColumn('updated_at', 'datetime', ['nullable' => true, 'default' => null])
            ->addColumn('deleted_at', 'datetime', ['nullable' => true, 'default' => null])
            ->addIndex(['legal_entity_id'], ['name' => 'departments_index_legal_entity_id'])
            ->addIndex(['parent_id'], ['name' => 'departments_index_parent_id'])
            ->addIndex(['responsible_user_id'], ['name' => 'departments_index_responsible_user_id'])
            ->addIndex(['is_active'], ['name' => 'departments_index_is_active'])
            ->addForeignKey(['legal_entity_id'], 'legal_entities', ['id'], [
                'name' => 'departments_fk_legal_entity',
                'delete' => 'SET NULL',
                'update' => 'CASCADE',
            ])
            ->addForeignKey(['parent_id'], 'departments', ['id'], [
                'name' => 'departments_fk_parent',
                'delete' => 'SET NULL',
                'update' => 'CASCADE',
            ])
            ->addForeignKey(['responsible_user_id'], 'users', ['id'], [
                'name' => 'departments_fk_responsible_user',
                'delete' => 'SET NULL',
                'update' => 'CASCADE',
            ])
            ->create();

        $this->database()->execute(
            'CREATE UNIQUE INDEX departments_unique_name_scope ON departments (lower(name), COALESCE(legal_entity_id, 0))',
        );
        $this->database()->execute(
            'CREATE UNIQUE INDEX departments_unique_code_scope ON departments (lower(code), COALESCE(legal_entity_id, 0)) WHERE code IS NOT NULL',
        );
        $this->database()->execute(
            'ALTER TABLE departments ADD CONSTRAINT departments_check_parent CHECK (parent_id <> id)',
        );

        foreach (self::ENTITY_TABLES as $table) {
            $this->table($table)
                ->addColumn('department_id', 'bigInteger', ['nullable' => true, 'default' => null])
                ->addIndex(['department_id'], ['name' => $table . '_index_department_id'])
                ->addForeignKey(['department_id'], 'departments', ['id'], [
                    'name' => $table . '_fk_department',
                    'delete' => 'SET NULL',
                    'update' => 'CASCADE',
                ])
                ->update();
        }
    }

    public function down(): void
    {
        foreach (self::ENTITY_TABLES as $table) {
            $this->table($table)
                ->dropForeignKey(['department_id'])
                ->dropIndex(['department_id'])
                ->dropColumn('department_id')
                ->update();
        }

        $this->table('departments')->drop();
    }
}
