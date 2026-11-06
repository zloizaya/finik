<?php

declare(strict_types=1);

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace App\Migration;

use Cycle\Migrations\Migration;

class OrmDefaultCreateDocuments extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('documents')
            ->addColumn('id', 'primary', ['nullable' => false])
            ->addColumn('number', 'string', ['size' => 64, 'nullable' => false])
            ->addColumn('kind', 'string', ['size' => 16, 'nullable' => false])
            ->addColumn('status', 'string', ['size' => 16, 'nullable' => false, 'default' => 'draft'])
            ->addColumn('issued_at', 'date', ['nullable' => false])
            ->addColumn('counterparty_id', 'bigInteger', ['nullable' => true, 'default' => null])
            ->addColumn('contract_id', 'bigInteger', ['nullable' => true, 'default' => null])
            ->addColumn('invoice_id', 'bigInteger', ['nullable' => true, 'default' => null])
            ->addColumn('project_id', 'bigInteger', ['nullable' => true, 'default' => null])
            ->addColumn('legal_entity_id', 'bigInteger', ['nullable' => true, 'default' => null])
            ->addColumn('amount', 'bigInteger', ['nullable' => true, 'default' => null])
            ->addColumn('currency', 'string', ['size' => 3, 'nullable' => false, 'default' => 'RUB'])
            ->addColumn('title', 'string', ['size' => 255, 'nullable' => true, 'default' => null])
            ->addColumn('description', 'text', ['nullable' => true, 'default' => null])
            ->addColumn('extra', 'jsonb', ['nullable' => true, 'default' => null])
            ->addColumn('signatures', 'jsonb', ['nullable' => true, 'default' => null])
            ->addColumn('source_entity_type', 'string', ['size' => 32, 'nullable' => true, 'default' => null])
            ->addColumn('source_entity_id', 'bigInteger', ['nullable' => true, 'default' => null])
            ->addColumn('created_by', 'bigInteger', ['nullable' => true, 'default' => null])
            ->addColumn('created_at', 'datetime', ['nullable' => false])
            ->addColumn('updated_at', 'datetime', ['nullable' => true, 'default' => null])
            ->addColumn('deleted_at', 'datetime', ['nullable' => true, 'default' => null])
            ->addColumn('archived_at', 'datetime', ['nullable' => true, 'default' => null])
            ->addColumn('archive_reason', 'string', ['size' => 255, 'nullable' => true, 'default' => null])
            ->addIndex(['counterparty_id', 'issued_at'], ['name' => 'documents_index_counterparty_issued'])
            ->addIndex(['kind', 'status'], ['name' => 'documents_index_kind_status'])
            ->addIndex(['project_id'], ['name' => 'documents_index_project_id'])
            ->addIndex(['legal_entity_id'], ['name' => 'documents_index_legal_entity_id'])
            ->addIndex(['archived_at'], ['name' => 'documents_index_archived_at'])
            ->addForeignKey(['counterparty_id'], 'counterparties', ['id'], [
                'name' => 'documents_fk_counterparty', 'delete' => 'SET NULL', 'update' => 'CASCADE',
            ])
            ->addForeignKey(['contract_id'], 'contracts', ['id'], [
                'name' => 'documents_fk_contract', 'delete' => 'SET NULL', 'update' => 'CASCADE',
            ])
            ->addForeignKey(['invoice_id'], 'invoices', ['id'], [
                'name' => 'documents_fk_invoice', 'delete' => 'SET NULL', 'update' => 'CASCADE',
            ])
            ->addForeignKey(['project_id'], 'projects', ['id'], [
                'name' => 'documents_fk_project', 'delete' => 'SET NULL', 'update' => 'CASCADE',
            ])
            ->addForeignKey(['legal_entity_id'], 'legal_entities', ['id'], [
                'name' => 'documents_fk_legal_entity', 'delete' => 'SET NULL', 'update' => 'CASCADE',
            ])
            ->addForeignKey(['created_by'], 'users', ['id'], [
                'name' => 'documents_fk_created_by', 'delete' => 'SET NULL', 'update' => 'CASCADE',
            ])
            ->create();

        // 0.11: NULL в counterparty_id не должен отключать уникальность.
        $this->database()->execute(
            'CREATE UNIQUE INDEX documents_kind_number_counterparty_unique '
            . 'ON documents (kind, number, COALESCE(counterparty_id, 0))',
        );

        $this->table('document_requirements')
            ->addColumn('id', 'primary', ['nullable' => false])
            ->addColumn('kind', 'string', ['size' => 16, 'nullable' => false])
            ->addColumn('field', 'string', ['size' => 32, 'nullable' => false])
            ->addColumn('label', 'string', ['size' => 255, 'nullable' => false])
            ->addColumn('is_required', 'boolean', ['nullable' => false, 'default' => true])
            ->addColumn('sort_order', 'integer', ['nullable' => false, 'default' => 0])
            ->addIndex(['kind', 'field'], ['name' => 'document_requirements_unique', 'unique' => true])
            ->create();
    }

    public function down(): void
    {
        $this->table('document_requirements')->drop()->delete();
        $this->table('documents')->drop()->delete();
    }
}
