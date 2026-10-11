<?php

declare(strict_types=1);

namespace App\Migration;

use Cycle\Migrations\Migration;

use function hash;

/**
 * API-токены: в БД хранится только sha256-хеш (token_hash, 64 символа).
 *
 * Plaintext-токены существующих сессий пере-hешируются (пользователи не
 * разлогиниваются), колонка `token` удаляется — утечка базы больше не даёт
 * рабочих сессий. Хеш односторонний, поэтому down() не восстанавливает
 * plaintext: колонка `token` возвращается структурно, заполненной хешами, и после
 * down требуется повторный логин.
 */
class ChangeApiTokensHashToken extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        // Колонка добавляется nullable: при NOT NULL PostgreSQL отвергает
        // ALTER, пока в таблице есть строки (backfill идёт после).
        $this->table('api_tokens')
            ->addColumn('token_hash', 'string', [
                'nullable' => true,
                'size' => 64,
            ])
            ->update();

        $rows = $this->database()->query('SELECT id, token FROM api_tokens')->fetchAll();
        foreach ($rows as $row) {
            $this->database()->execute(
                'UPDATE api_tokens SET token_hash = :tokenHash WHERE id = :id',
                [
                    'tokenHash' => hash('sha256', (string) $row['token']),
                    'id' => $row['id'],
                ],
            );
        }

        // После backfill: NOT NULL + unique-индекс.
        $this->table('api_tokens')
            ->alterColumn('token_hash', 'string', [
                'nullable' => false,
                'size' => 64,
            ])
            ->addIndex(['token_hash'], ['name' => 'api_tokens_index_token_hash', 'unique' => true])
            ->update();

        $this->table('api_tokens')->dropColumn('token')->update();
    }

    public function down(): void
    {
        $this->table('api_tokens')
            ->addColumn('token', 'string', [
                'nullable' => false,
                'size' => 128,
            ])
            ->addIndex(['token'], ['name' => 'api_tokens_index_token', 'unique' => true])
            ->update();

        // Plaintext восстановить нельзя: хеш односторонний. Заполняем token
        // хешем (уникальность сохраняется) — токены после down не авторизуют.
        $this->database()->execute('UPDATE api_tokens SET token = token_hash');

        $this->table('api_tokens')->dropColumn('token_hash')->update();
    }
}
