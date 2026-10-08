<?php

declare(strict_types=1);

use Cycle\Migrations\Migration;

/**
 * Этап N4 — Группа компаний: сквозная колонка legal_entity_id.
 *
 * Nullable FK legal_entity_id → legal_entities.id (ON DELETE SET NULL) в
 * 8 таблицах: кошельки, контрагенты, договора, счета, транзакции, ОС,
 * сотрудники, налоговые профили. Транзакции получают прямой FK (списки и
 * агрегаты отчётов фильтруются без JOIN через кошелёк).
 *
 * Миграция данных (обратная совместимость): все существующие записи
 * привязываются к юрлицу «Основное», созданному в предыдущей миграции;
 * транзакции наследуют legal_entity_id своего кошелька.
 *
 * Индекс по (legal_entity_id, date) для transactions — основной сценарий
 * фильтрации отчётов; по остальным таблицам — plain-индекс.
 */
class ChangeAddLegalEntityId extends Migration
{
    protected const DATABASE = 'default';

    /**
     * Таблица => [имя FK, имя индекса, колонки индекса].
     *
     * @var array<string, array{string, string, list<string>}>
     */
    private const TABLES = [
        'wallet' => ['wallet_foreign_legal_entity_id', 'wallet_index_legal_entity_id', ['legal_entity_id']],
        'counterparties' => ['counterparties_foreign_legal_entity_id', 'counterparties_index_legal_entity_id', ['legal_entity_id']],
        'contracts' => ['contracts_foreign_legal_entity_id', 'contracts_index_legal_entity_id', ['legal_entity_id']],
        'invoices' => ['invoices_foreign_legal_entity_id', 'invoices_index_legal_entity_id', ['legal_entity_id']],
        'transactions' => ['transactions_foreign_legal_entity_id', 'transactions_index_legal_entity_id_date', ['legal_entity_id', 'date']],
        'fixed_assets' => ['fixed_assets_foreign_legal_entity_id', 'fixed_assets_index_legal_entity_id', ['legal_entity_id']],
        'employees' => ['employees_foreign_legal_entity_id', 'employees_index_legal_entity_id', ['legal_entity_id']],
        'tax_profiles' => ['tax_profiles_foreign_legal_entity_id', 'tax_profiles_index_legal_entity_id', ['legal_entity_id']],
    ];

    public function up(): void
    {
        foreach (self::TABLES as $table => [$fkName, $indexName, $indexColumns]) {
            $this->table($table)
                ->addColumn('legal_entity_id', 'bigInteger', [
                    'nullable' => true,
                    'default' => null,
                ])
                ->addForeignKey(['legal_entity_id'], 'legal_entities', ['id'], [
                    'name' => $fkName,
                    'delete' => 'SET NULL',
                    'update' => 'CASCADE',
                    'indexCreate' => false,
                ])
                ->addIndex($indexColumns, ['name' => $indexName, 'unique' => false])
                ->update();
        }

        // Кошельки и всё остальное — к «Основному».
        $this->database()->execute(
            "UPDATE wallet SET legal_entity_id = (SELECT id FROM legal_entities WHERE name = 'Основное' LIMIT 1)"
            . ' WHERE legal_entity_id IS NULL',
        );
        foreach (['counterparties', 'contracts', 'invoices', 'fixed_assets', 'employees', 'tax_profiles'] as $table) {
            $this->database()->execute(
                "UPDATE {$table} SET legal_entity_id = (SELECT id FROM legal_entities WHERE name = 'Основное' LIMIT 1)"
                . ' WHERE legal_entity_id IS NULL',
            );
        }

        // Транзакции наследуют юрлицо кошелька, остальное (без кошелька) — «Основное».
        $this->database()->execute(
            'UPDATE transactions t SET legal_entity_id = w.legal_entity_id'
            . ' FROM wallet w WHERE t.wallet_id = w.id AND w.legal_entity_id IS NOT NULL',
        );
        $this->database()->execute(
            'UPDATE transactions SET legal_entity_id = (SELECT id FROM legal_entities WHERE name = \'Основное\' LIMIT 1)'
            . ' WHERE legal_entity_id IS NULL',
        );
    }

    public function down(): void
    {
        foreach (self::TABLES as $table => [$fkName, $indexName, $indexColumns]) {
            $this->table($table)
                ->dropIndex($indexColumns)
                ->dropForeignKey(['legal_entity_id'])
                ->dropColumn('legal_entity_id')
                ->update();
        }
    }
}
