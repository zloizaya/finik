<?php

declare(strict_types=1);

use Cycle\Migrations\Migration;

/**
 * Этап N3 — внешнее согласование заявок (email / Telegram / MAX).
 *
 * Таблица approval_tokens: одноразовый подписанный-по-БД токен на каждого
 * согласующего текущего шага. Токен выдаётся при переводе заявки в pending
 * и при повторной отправке (регенерация прогорает прежний: один активный
 * на approver). Срок жизни — 24 часа (expiresAt), использование фиксируется
 * в usedAt.
 */
class CreateApprovalTokens extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('approval_tokens')
            ->addColumn('id', 'primary', [
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('token', 'string', [
                'nullable' => false,
                'size' => 64,
                'default' => null,
            ])
            ->addColumn('request_id', 'bigInteger', [
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('approver_id', 'bigInteger', [
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('expires_at', 'datetime', [
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('used_at', 'datetime', [
                'nullable' => true,
                'default' => null,
            ])
            ->addColumn('created_at', 'datetime', [
                'nullable' => false,
                'default' => null,
            ])
            ->addIndex(['token'], ['name' => 'u_approval_tokens_token', 'unique' => true])
            ->addIndex(['request_id', 'approver_id'], ['name' => 'approval_tokens_index_request_approver'])
            ->addForeignKey(['request_id'], 'payment_requests', ['id'], [
                'name' => 'approval_tokens_foreign_request_id',
                'delete' => 'CASCADE',
                'update' => 'CASCADE',
                'indexCreate' => true,
            ])
            ->addForeignKey(['approver_id'], 'users', ['id'], [
                'name' => 'approval_tokens_foreign_approver_id',
                'delete' => 'CASCADE',
                'update' => 'CASCADE',
                'indexCreate' => true,
            ])
            ->create();
    }

    public function down(): void
    {
        $this->table('approval_tokens')->drop();
    }
}