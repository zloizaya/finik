<?php

declare(strict_types=1);

namespace App\Migration;

use Cycle\Migrations\Migration;

/**
 * Идемпотентность привязывается к пользователю.
 *
 * Раньше ключ `Idempotency-Key` был глобальным: одинаковая строка у двух разных
 * пользователей конфликтовала (или, что хуже, воспроизводила чужой ответ).
 * Теперь ключ уникален в паре с `user_id`, анонимные запросы хранят пустую строку
 * (в Postgres NULL в unique-индексе не конфликтует с самим собой).
 */
class OrmDefaultChangeIdempotencyKeysAddUserId extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        if (!$this->table('idempotency_keys')->getSchema()->hasColumn('user_id')) {
            $this->table('idempotency_keys')
                ->addColumn('user_id', 'string', [
                    'length' => 64,
                    'nullable' => true,
                    'default' => null,
                ])
                ->update();
        }

        // Существующие ключи не имели владельца — считаем их анонимными.
        $this->database()->execute(
            'UPDATE "idempotency_keys" SET "user_id" = \'\' WHERE "user_id" IS NULL',
        );

        $this->table('idempotency_keys')
            ->alterColumn('user_id', 'string', [
                'length' => 64,
                'nullable' => false,
                'default' => '',
            ])
            ->update();

        // Старый уникальный индекс по одному ключу мешает разным пользователям
        // использовать одну и ту же строку Idempotency-Key.
        if ($this->table('idempotency_keys')->getSchema()->hasIndex(['idempotency_key'])) {
            $this->table('idempotency_keys')->dropIndex(['idempotency_key'])->update();
        }

        if (!$this->table('idempotency_keys')->getSchema()->hasIndex(['idempotency_key', 'user_id'])) {
            $this->table('idempotency_keys')
                ->addIndex(['idempotency_key', 'user_id'], [
                    'name' => 'idempotency_keys_index_key_user',
                    'unique' => true,
                ])
                ->update();
        }
    }

    public function down(): void
    {
        if ($this->table('idempotency_keys')->getSchema()->hasIndex(['idempotency_key', 'user_id'])) {
            $this->table('idempotency_keys')->dropIndex(['idempotency_key', 'user_id'])->update();
        }

        if (!$this->table('idempotency_keys')->getSchema()->hasIndex(['idempotency_key'])) {
            $this->table('idempotency_keys')
                ->addIndex(['idempotency_key'], [
                    'name' => 'idempotency_keys_index_key',
                    'unique' => true,
                ])
                ->update();
        }

        if ($this->table('idempotency_keys')->getSchema()->hasColumn('user_id')) {
            $this->table('idempotency_keys')->dropColumn('user_id')->update();
        }
    }
}
