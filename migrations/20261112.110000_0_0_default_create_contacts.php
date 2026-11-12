<?php

declare(strict_types=1);

namespace App\Migration;

use Cycle\Migrations\Migration;

/**
 * Контакты — физлица, с которыми работает компания.
 *
 * Контакт может быть привязан к контрагенту (NULL — самостоятельный клиент).
 */
class OrmDefault20261112110000CreateContacts extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('contacts')
            ->addColumn('id', 'primary', ['nullable' => false])
            ->addColumn('full_name', 'string', ['size' => 255, 'nullable' => false])
            ->addColumn('position', 'string', ['size' => 255, 'nullable' => true, 'default' => null])
            ->addColumn('phone', 'string', ['size' => 20, 'nullable' => true, 'default' => null])
            ->addColumn('email', 'string', ['size' => 255, 'nullable' => true, 'default' => null])
            ->addColumn('counterparty_id', 'bigInteger', ['nullable' => true, 'default' => null])
            ->addColumn('responsible_id', 'bigInteger', ['nullable' => true, 'default' => null])
            ->addColumn('status', 'string', ['size' => 16, 'nullable' => false, 'default' => 'active'])
            ->addColumn('tags', 'jsonb', ['nullable' => true, 'default' => null])
            ->addColumn('notes', 'text', ['nullable' => true, 'default' => null])
            ->addColumn('created_at', 'datetime', ['nullable' => false])
            ->addColumn('updated_at', 'datetime', ['nullable' => true, 'default' => null])
            ->addColumn('deleted_at', 'datetime', ['nullable' => true, 'default' => null])
            ->addIndex(['counterparty_id'], ['name' => 'contacts_index_counterparty_id'])
            ->addIndex(['status'], ['name' => 'contacts_index_status'])
            ->addIndex(['full_name'], ['name' => 'contacts_index_full_name'])
            ->addForeignKey(['counterparty_id'], 'counterparties', ['id'], [
                'name' => 'contacts_fk_counterparty',
                'delete' => 'SET NULL',
                'update' => 'CASCADE',
                'indexCreate' => false,
            ])
            ->addForeignKey(['responsible_id'], 'users', ['id'], [
                'name' => 'contacts_fk_responsible',
                'delete' => 'SET NULL',
                'update' => 'CASCADE',
            ])
            ->create();

        // Частичные уникальные индексы: мягко удалённые контакты не мешают
        // повторному использованию телефона и email.
        $this->database()->execute(
            'CREATE UNIQUE INDEX contacts_index_phone_unique ON contacts (phone) '
            . 'WHERE deleted_at IS NULL AND phone IS NOT NULL',
        );
        $this->database()->execute(
            'CREATE UNIQUE INDEX contacts_index_email_unique ON contacts (lower(email)) '
            . 'WHERE deleted_at IS NULL AND email IS NOT NULL',
        );
    }

    public function down(): void
    {
        $this->database()->execute('DROP INDEX IF EXISTS contacts_index_phone_unique');
        $this->database()->execute('DROP INDEX IF EXISTS contacts_index_email_unique');
        $this->table('contacts')->drop();
    }
}
