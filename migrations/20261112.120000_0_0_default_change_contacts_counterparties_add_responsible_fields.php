<?php

declare(strict_types=1);

namespace App\Migration;

use Cycle\Migrations\Migration;

/**
 * Ответственный пользователь и флаг доступности для контактов и контрагентов.
 *
 * У контактов колонка `responsible_id` уже существует (см. create_contacts),
 * здесь добавляется только флаг `is_available_for_all`. У контрагентов
 * добавляются оба поля.
 */
class OrmDefaultChangeContactsCounterpartiesAddResponsibleFields extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('counterparties')
            ->addColumn('responsible_user_id', 'bigInteger', ['nullable' => true, 'default' => null])
            ->addColumn('is_available_for_all', 'boolean', ['nullable' => false, 'default' => true])
            ->addForeignKey(['responsible_user_id'], 'users', ['id'], [
                'name' => 'counterparties_fk_responsible_user',
                'delete' => 'SET NULL',
                'update' => 'CASCADE',
            ])
            ->update();

        $this->table('contacts')
            ->addColumn('is_available_for_all', 'boolean', ['nullable' => false, 'default' => true])
            ->update();
    }

    public function down(): void
    {
        $this->table('contacts')
            ->dropColumn('is_available_for_all')
            ->update();

        $this->table('counterparties')
            ->dropForeignKey('counterparties_fk_responsible_user')
            ->dropColumn('is_available_for_all')
            ->dropColumn('responsible_user_id')
            ->update();
    }
}
