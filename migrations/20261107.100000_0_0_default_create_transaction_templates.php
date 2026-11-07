<?php

declare(strict_types=1);

namespace App\Migration;

use Cycle\Migrations\Migration;

class OrmDefaultCreateTransactionTemplates extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('transaction_templates')
            ->addColumn('id', 'primary', ['nullable' => false])
            ->addColumn('name', 'string', ['size' => 255, 'nullable' => false])
            ->addColumn('type', 'string', ['size' => 16, 'nullable' => false])
            ->addColumn('wallet_id', 'bigInteger', ['nullable' => true, 'default' => null])
            ->addColumn('to_wallet_id', 'bigInteger', ['nullable' => true, 'default' => null])
            ->addColumn('category_id', 'bigInteger', ['nullable' => true, 'default' => null])
            ->addColumn('counterparty_id', 'bigInteger', ['nullable' => true, 'default' => null])
            ->addColumn('project_id', 'bigInteger', ['nullable' => true, 'default' => null])
            ->addColumn('amount', 'bigInteger', ['nullable' => true, 'default' => null])
            ->addColumn('description', 'text', ['nullable' => true, 'default' => null])
            ->addColumn('vat_rate', 'integer', ['nullable' => true, 'default' => null])
            ->addColumn('vat_included', 'boolean', ['nullable' => false, 'default' => true])
            ->addColumn('created_by', 'bigInteger', ['nullable' => false])
            ->addColumn('legal_entity_id', 'bigInteger', ['nullable' => true, 'default' => null])
            ->addColumn('is_shared', 'boolean', ['nullable' => false, 'default' => false])
            ->addColumn('created_at', 'datetime', ['nullable' => false])
            ->addColumn('updated_at', 'datetime', ['nullable' => true, 'default' => null])
            ->addColumn('deleted_at', 'datetime', ['nullable' => true, 'default' => null])
            ->addIndex(['created_by'], ['name' => 'transaction_templates_index_created_by'])
            ->addIndex(['legal_entity_id'], ['name' => 'transaction_templates_index_legal_entity_id'])
            ->addForeignKey(['created_by'], 'users', ['id'], ['name' => 'transaction_templates_fk_created_by', 'delete' => 'CASCADE', 'update' => 'CASCADE'])
            ->addForeignKey(['wallet_id'], 'wallet', ['id'], ['name' => 'transaction_templates_fk_wallet', 'delete' => 'SET NULL', 'update' => 'CASCADE'])
            ->addForeignKey(['to_wallet_id'], 'wallet', ['id'], ['name' => 'transaction_templates_fk_to_wallet', 'delete' => 'SET NULL', 'update' => 'CASCADE'])
            ->addForeignKey(['category_id'], 'category', ['id'], ['name' => 'transaction_templates_fk_category', 'delete' => 'SET NULL', 'update' => 'CASCADE'])
            ->addForeignKey(['counterparty_id'], 'counterparties', ['id'], ['name' => 'transaction_templates_fk_counterparty', 'delete' => 'SET NULL', 'update' => 'CASCADE'])
            ->addForeignKey(['project_id'], 'projects', ['id'], ['name' => 'transaction_templates_fk_project', 'delete' => 'SET NULL', 'update' => 'CASCADE'])
            ->addForeignKey(['legal_entity_id'], 'legal_entities', ['id'], ['name' => 'transaction_templates_fk_legal_entity', 'delete' => 'SET NULL', 'update' => 'CASCADE'])
            ->create();

        $this->database()->execute(
            "CREATE UNIQUE INDEX transaction_templates_unique_name ON transaction_templates (created_by, COALESCE(legal_entity_id, 0), lower(name))",
        );
        $this->database()->execute(
            "ALTER TABLE transaction_templates ADD CONSTRAINT transaction_templates_check_type CHECK (type IN ('income', 'expense', 'transfer'))",
        );
        $this->database()->execute(
            'ALTER TABLE transaction_templates ADD CONSTRAINT transaction_templates_check_amount CHECK (amount IS NULL OR amount > 0)',
        );
        $this->database()->execute(
            'ALTER TABLE transaction_templates ADD CONSTRAINT transaction_templates_check_transfer CHECK ('
            . "(type <> 'transfer') OR (wallet_id IS NOT NULL AND to_wallet_id IS NOT NULL AND wallet_id <> to_wallet_id))",
        );
        $this->database()->execute(
            'ALTER TABLE transaction_templates ADD CONSTRAINT transaction_templates_check_non_transfer CHECK ('
            . "(type = 'transfer') OR (to_wallet_id IS NULL))",
        );
    }

    public function down(): void
    {
        $this->table('transaction_templates')->drop();
    }
}
