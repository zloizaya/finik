<?php

declare(strict_types=1);

use Cycle\Migrations\Migration;

/**
 * Боты для мессенджеров: привязка аккаунта к пользователю Finik.
 *
 * bot_user_links: «человек в Telegram/MAX = пользователь Finik».
 * Уникальный индекс (provider, external_user_id) — один аккаунт мессенджера
 * привязан ровно к одному пользователю; при повторной привязке запись
 * переиспользуется. Наоборот, сотрудник может использовать бота из двух
 * мессенджеров (по строке на провайдера), поэтому уникальности по user_id нет.
 */
class CreateBotUserLinks extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('bot_user_links')
            ->addColumn('id', 'primary', [
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('provider', 'string', [
                'nullable' => false,
                'default' => null,
                'length' => 20,
            ])
            ->addColumn('external_user_id', 'string', [
                'nullable' => false,
                'default' => null,
                'length' => 100,
            ])
            ->addColumn('user_id', 'bigInteger', [
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('display_name', 'string', [
                'nullable' => true,
                'default' => null,
                'length' => 100,
            ])
            ->addColumn('created_at', 'datetime', [
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('updated_at', 'datetime', [
                'nullable' => true,
                'default' => null,
            ])
            ->addForeignKey(['user_id'], 'users', ['id'], [
                'name' => 'bot_user_links_foreign_user_id',
                'delete' => 'CASCADE',
                'update' => 'CASCADE',
                'indexCreate' => true,
            ])
            ->addIndex(['provider', 'external_user_id'], [
                'name' => 'u_bot_user_links_provider_external',
                'unique' => true,
            ])
            ->create();
    }

    public function down(): void
    {
        $this->table('bot_user_links')->drop();
    }
}