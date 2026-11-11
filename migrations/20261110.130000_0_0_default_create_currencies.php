<?php

declare(strict_types=1);

namespace App\Migration;

use Cycle\Migrations\Migration;

/**
 * Справочник валют.
 *
 * `minor_units` — число знаков после запятой (фиат: 0..4). Суммы хранятся
 * в минорных единицах, поэтому масштаб валюты — часть контракта денег.
 */
class OrmDefaultCreateCurrencies extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('currencies')
            ->addColumn('code', 'string', ['size' => 3, 'nullable' => false])
            ->addColumn('name', 'string', ['size' => 128, 'nullable' => false])
            ->addColumn('symbol', 'string', ['size' => 8, 'nullable' => true, 'default' => null])
            ->addColumn('minor_units', 'smallInteger', ['nullable' => false, 'default' => 2])
            ->addColumn('is_active', 'boolean', ['nullable' => false, 'default' => true])
            ->addColumn('sort_order', 'integer', ['nullable' => false, 'default' => 0])
            ->addColumn('created_at', 'datetime', ['nullable' => false])
            ->addColumn('updated_at', 'datetime', ['nullable' => true, 'default' => null])
            ->setPrimaryKeys(['code'])
            ->create();

        $this->database()->execute(
            'ALTER TABLE currencies ADD CONSTRAINT currencies_minor_units_check '
            . 'CHECK (minor_units BETWEEN 0 AND 4)',
        );
    }

    public function down(): void
    {
        $this->table('currencies')->drop();
    }
}
