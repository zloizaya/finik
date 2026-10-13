<?php

declare(strict_types=1);

use Cycle\Migrations\Migration;

class ChangeApprovalRequestsAddRuleId extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('approval_requests')
            ->addColumn('rule_id', 'integer', ['nullable' => true])
            ->addIndex(['rule_id'])
            ->addForeignKey(
                ['rule_id'],
                'approval_rules',
                ['id'],
                ['delete' => 'SET NULL', 'update' => 'CASCADE', 'name' => 'fk_approval_request_rule'],
            )
            ->update();
    }

    public function down(): void
    {
        $this->table('approval_requests')
            ->dropForeignKey('rule_id')
            ->dropIndex(['rule_id'])
            ->removeColumn('rule_id')
            ->update();
    }
}
