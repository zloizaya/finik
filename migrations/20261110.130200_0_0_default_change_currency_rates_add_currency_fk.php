<?php

declare(strict_types=1);

namespace App\Migration;

use Cycle\Migrations\Migration;

/**
 * Ссылка курсов на справочник валют.
 *
 * Выполняется после бэкфилла `currencies`; валюту с существующими курсами
 * удалить нельзя, код можно переименовать (каскадное обновление).
 */
class OrmDefaultChangeCurrencyRatesAddCurrencyFk extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('currency_rates')
            ->addForeignKey(['currency'], 'currencies', ['code'], [
                'name' => 'currency_rates_fk_currency',
                'delete' => 'RESTRICT',
                'update' => 'CASCADE',
                'indexCreate' => false,
            ])
            ->addForeignKey(['base_currency'], 'currencies', ['code'], [
                'name' => 'currency_rates_fk_base_currency',
                'delete' => 'RESTRICT',
                'update' => 'CASCADE',
                'indexCreate' => false,
            ])
            ->update();
    }

    public function down(): void
    {
        $this->table('currency_rates')
            ->dropForeignKey(['currency'])
            ->dropForeignKey(['base_currency'])
            ->update();
    }
}
