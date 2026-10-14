<?php

declare(strict_types=1);

use Cycle\Migrations\Migration;

/**
 * Боты для мессенджеров: журнал обработанных webhook-updates.
 *
 * bot_processed_updates: (provider, update_id) — ключ идемпотентности.
 * Мессенджер повторяет вызов webhook'а, если не получил 200 вовремя
 * (таймаут сети, рестарт воркера). Без этой таблицы повтор создал бы
 * дубликат транзакции.
 *
 * Строки ничего не хранят, кроме ключа и времени — вычистка устаревших
 * делается консольной командой `bot:updates:purge`.
 */
class CreateBotProcessedUpdates extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('bot_processed_updates')
            ->addColumn('id', 'primary', [
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('provider', 'string', [
                'nullable' => false,
                'default' => null,
                'length' => 20,
            ])
            ->addColumn('update_id', 'string', [
                'nullable' => false,
                'default' => null,
                'length' => 64,
            ])
            ->addColumn('processed_at', 'datetime', [
                'nullable' => false,
                'default' => null,
            ])
            ->addIndex(['provider', 'update_id'], [
                'name' => 'u_bot_processed_updates_provider_update',
                'unique' => true,
            ])
            ->addIndex(['processed_at'], [
                'name' => 'bot_processed_updates_index_processed_at',
            ])
            ->create();
    }

    public function down(): void
    {
        $this->table('bot_processed_updates')->drop();
    }
}
