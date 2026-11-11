<?php

declare(strict_types=1);

namespace App\Migration;

use Cycle\Migrations\Migration;

/**
 * Заголовки бухгалтерских проводок (двойная запись).
 *
 * `source_entity_type`/`source_entity_id`/`event_type` — идемпотентность
 * авто-проводок: повторная обработка события не создаёт дубль. `failed`
 * и `error_message` — outbox для повторной попытки.
 */
class OrmDefaultCreateAccountingEntries extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('accounting_entries')
            ->addColumn('id', 'primary', ['nullable' => false])
            ->addColumn('entry_date', 'date', ['nullable' => false])
            ->addColumn('description', 'string', ['size' => 255, 'nullable' => false])
            ->addColumn('source_entity_type', 'string', ['size' => 32, 'nullable' => true, 'default' => null])
            ->addColumn('source_entity_id', 'bigInteger', ['nullable' => true, 'default' => null])
            ->addColumn('event_type', 'string', ['size' => 32, 'nullable' => false])
            ->addColumn('deal_id', 'bigInteger', ['nullable' => true, 'default' => null])
            ->addColumn('status', 'string', ['size' => 16, 'nullable' => false, 'default' => 'draft'])
            ->addColumn('error_message', 'text', ['nullable' => true, 'default' => null])
            ->addColumn('posted_at', 'datetime', ['nullable' => true, 'default' => null])
            ->addColumn('reversal_of_id', 'bigInteger', ['nullable' => true, 'default' => null])
            ->addColumn('created_by', 'bigInteger', ['nullable' => true, 'default' => null])
            ->addColumn('created_at', 'datetime', ['nullable' => false])
            ->addColumn('updated_at', 'datetime', ['nullable' => true, 'default' => null])
            ->addIndex(['entry_date'], ['name' => 'accounting_entries_index_entry_date'])
            ->addIndex(['deal_id'], ['name' => 'accounting_entries_index_deal_id'])
            ->addIndex(['status'], ['name' => 'accounting_entries_index_status'])
            ->addIndex(['reversal_of_id'], ['name' => 'accounting_entries_index_reversal_of_id'])
            ->addIndex(['created_by'], ['name' => 'accounting_entries_index_created_by'])
            ->addForeignKey(['deal_id'], 'deals', ['id'], [
                'name' => 'accounting_entries_fk_deal',
                'delete' => 'SET NULL',
                'update' => 'CASCADE',
                'indexCreate' => false,
            ])
            ->addForeignKey(['reversal_of_id'], 'accounting_entries', ['id'], [
                'name' => 'accounting_entries_fk_reversal_of',
                'delete' => 'SET NULL',
                'update' => 'CASCADE',
                'indexCreate' => false,
            ])
            ->addForeignKey(['created_by'], 'users', ['id'], [
                'name' => 'accounting_entries_fk_created_by',
                'delete' => 'SET NULL',
                'update' => 'CASCADE',
                'indexCreate' => false,
            ])
            ->create();

        $this->database()->execute(
            'CREATE UNIQUE INDEX accounting_entries_unique_source '
            . 'ON accounting_entries (source_entity_type, source_entity_id, event_type) '
            . 'WHERE source_entity_type IS NOT NULL AND source_entity_id IS NOT NULL',
        );
    }

    public function down(): void
    {
        $this->table('accounting_entries')->drop();
    }
}
