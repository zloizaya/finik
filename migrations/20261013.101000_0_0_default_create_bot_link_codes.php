<?php

declare(strict_types=1);

use Cycle\Migrations\Migration;

/**
 * Боты для мессенджеров: одноразовые коды привязки аккаунта.
 *
 * bot_link_codes: код из 6 цифр, который сотрудник отправляет боту командой
 * `/link <код>`. Живёт 10 минут (`BotLinkCode::TTL_MINUTES`), сгорает после
 * использования (строка удаляется) или по истечении.
 *
 * Отдельная таблица вместо `settings`: кодов много (по одному на сотрудника),
 * они массово удаляются и не должны попадать в справочник настроек.
 */
class CreateBotLinkCodes extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('bot_link_codes')
            ->addColumn('id', 'primary', [
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('code', 'string', [
                'nullable' => false,
                'default' => null,
                'length' => 6,
            ])
            ->addColumn('user_id', 'bigInteger', [
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('expires_at', 'datetime', [
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('created_at', 'datetime', [
                'nullable' => false,
                'default' => null,
            ])
            ->addForeignKey(['user_id'], 'users', ['id'], [
                'name' => 'bot_link_codes_foreign_user_id',
                'delete' => 'CASCADE',
                'update' => 'CASCADE',
                'indexCreate' => true,
            ])
            ->addIndex(['code'], [
                'name' => 'u_bot_link_codes_code',
                'unique' => true,
            ])
            ->addIndex(['expires_at'], [
                'name' => 'bot_link_codes_index_expires_at',
            ])
            ->create();
    }

    public function down(): void
    {
        $this->table('bot_link_codes')->drop();
    }
}