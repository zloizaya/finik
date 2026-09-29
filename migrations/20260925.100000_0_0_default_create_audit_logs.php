<?php

declare(strict_types=1);

namespace App\Migration;

use Cycle\Migrations\Migration;

class OrmDefaultCreateAuditLogs extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('audit_logs')
            ->addColumn('id', 'primary', [
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('entity_type', 'string', [
                'nullable' => false,
                'size' => 64,
                'default' => null,
            ])
            ->addColumn('entity_id', 'string', [
                'nullable' => false,
                'size' => 64,
                'default' => null,
            ])
            ->addColumn('action', 'string', [
                'nullable' => false,
                'size' => 16,
                'default' => null,
            ])
            ->addColumn('user_id', 'string', [
                'nullable' => true,
                'size' => 64,
                'default' => null,
            ])
            ->addColumn('changes', 'json', [
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('created_at', 'datetime', [
                'nullable' => false,
                'default' => null,
            ])
            ->addIndex(['entity_type', 'entity_id', 'created_at'], ['name' => 'audit_logs_index_entity', 'unique' => false])
            ->addIndex(['user_id', 'created_at'], ['name' => 'audit_logs_index_user', 'unique' => false])
            ->setPrimaryKeys(['id'])
            ->create();
    }

    public function down(): void
    {
        $this->table('audit_logs')->drop();
    }
}