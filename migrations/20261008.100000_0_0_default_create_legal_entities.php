<?php

declare(strict_types=1);

use Cycle\Migrations\Migration;

/**
 * Этап N4 — Группа компаний: юридические лица.
 *
 * legal_entities: name unique, inn unique (nullable — в Postgres NULL не
 * конфликтует), tax_regime — enum TaxRegime строкой (20), isActive.
 * При создании сидится единственное юрлицо «Основное» — обратная
 * совместимость: существующие записи привязываются к нему в следующей
 * миграции.
 */
class CreateLegalEntities extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('legal_entities')
            ->addColumn('id', 'primary', [
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('name', 'string', [
                'nullable' => false,
                'size' => 255,
                'default' => null,
            ])
            ->addColumn('inn', 'string', [
                'nullable' => true,
                'size' => 12,
                'default' => null,
            ])
            ->addColumn('kpp', 'string', [
                'nullable' => true,
                'size' => 9,
                'default' => null,
            ])
            ->addColumn('ogrn', 'string', [
                'nullable' => true,
                'size' => 15,
                'default' => null,
            ])
            ->addColumn('tax_regime', 'string', [
                'nullable' => false,
                'size' => 20,
                'default' => 'usn_income',
            ])
            ->addColumn('tax_rate', 'integer', [
                'nullable' => true,
                'default' => null,
            ])
            ->addColumn('region', 'string', [
                'nullable' => true,
                'size' => 20,
                'default' => null,
            ])
            ->addColumn('currency', 'string', [
                'nullable' => false,
                'size' => 3,
                'default' => 'RUB',
            ])
            ->addColumn('is_active', 'boolean', [
                'nullable' => false,
                'default' => true,
            ])
            ->addColumn('created_at', 'datetime', [
                'nullable' => false,
                'default' => null,
            ])
            ->addColumn('updated_at', 'datetime', [
                'nullable' => true,
                'default' => null,
            ])
            ->addIndex(['name'], ['name' => 'u_legal_entities_name', 'unique' => true])
            ->addIndex(['inn'], ['name' => 'u_legal_entities_inn', 'unique' => true])
            ->create();

        $this->database()->execute(
            "INSERT INTO legal_entities (name, tax_regime, currency, is_active, created_at)"
            . " VALUES ('Основное', 'usn_income', 'RUB', true, NOW())",
        );
    }

    public function down(): void
    {
        $this->table('legal_entities')->drop();
    }
}
