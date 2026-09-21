<?php

declare(strict_types=1);

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as published
 * by the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

namespace App\Migration;

use Cycle\Migrations\Migration;

class OrmDefaultCreateInitialSchema extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('wallet')
        ->addColumn('created_at', 'datetime', [
            'nullable' => false,
            'defaultValue' => 'CURRENT_TIMESTAMP',
            'withTimezone' => false,
            'comment' => '',
        ])
        ->addColumn('updated_at', 'datetime', [
            'nullable' => true,
            'defaultValue' => null,
            'withTimezone' => false,
            'comment' => '',
        ])
        ->addColumn('id', 'primary', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
        ->addColumn('name', 'string', ['nullable' => false, 'defaultValue' => null, 'size' => 255, 'comment' => ''])
        ->addColumn('currency', 'string', ['nullable' => false, 'defaultValue' => null, 'size' => 3, 'comment' => ''])
        ->addColumn('is_active', 'boolean', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
        ->setPrimaryKeys(['id'])
        ->create();
        $this->table('category')
        ->addColumn('created_at', 'datetime', [
            'nullable' => false,
            'defaultValue' => 'CURRENT_TIMESTAMP',
            'withTimezone' => false,
            'comment' => '',
        ])
        ->addColumn('updated_at', 'datetime', [
            'nullable' => true,
            'defaultValue' => null,
            'withTimezone' => false,
            'comment' => '',
        ])
        ->addColumn('id', 'primary', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
        ->addColumn('name', 'string', ['nullable' => false, 'defaultValue' => null, 'size' => 255, 'comment' => ''])
        ->addColumn('type', 'string', ['nullable' => false, 'defaultValue' => null, 'size' => 16, 'comment' => ''])
        ->addColumn('parent_id', 'integer', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->addIndex(['parent_id'], ['name' => 'category_index_parent_id_6ab1338c7557d', 'unique' => false])
        ->addForeignKey(['parent_id'], 'category', ['id'], [
            'name' => 'category_foreign_parent_id_6ab1338c75651',
            'delete' => 'CASCADE',
            'update' => 'CASCADE',
            'indexCreate' => true,
        ])
        ->setPrimaryKeys(['id'])
        ->create();
        $this->table('transactions')
        ->addColumn('created_at', 'datetime', [
            'nullable' => false,
            'defaultValue' => 'CURRENT_TIMESTAMP',
            'withTimezone' => false,
            'comment' => '',
        ])
        ->addColumn('updated_at', 'datetime', [
            'nullable' => true,
            'defaultValue' => null,
            'withTimezone' => false,
            'comment' => '',
        ])
        ->addColumn('id', 'primary', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
        ->addColumn('type', 'string', ['nullable' => false, 'defaultValue' => null, 'size' => 16, 'comment' => ''])
        ->addColumn('amount', 'bigInteger', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
        ->addColumn('date', 'datetime', ['nullable' => false, 'defaultValue' => null, 'withTimezone' => false, 'comment' => ''])
        ->addColumn('description', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 255, 'comment' => ''])
        ->addColumn('counterparty', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 255, 'comment' => ''])
        ->addColumn('vat_rate', 'integer', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->addColumn('transfer_group_id', 'bigInteger', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->addColumn('wallet_id', 'integer', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
        ->addColumn('category_id', 'integer', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->addIndex(['wallet_id'], ['name' => 'transactions_index_wallet_id_6ab1338c752ae', 'unique' => false])
        ->addIndex(['category_id'], ['name' => 'transactions_index_category_id_6ab1338c75c11', 'unique' => false])
        ->addForeignKey(['wallet_id'], 'wallet', ['id'], [
            'name' => 'transactions_foreign_wallet_id_6ab1338c75380',
            'delete' => 'CASCADE',
            'update' => 'CASCADE',
            'indexCreate' => true,
        ])
        ->addForeignKey(['category_id'], 'category', ['id'], [
            'name' => 'transactions_foreign_category_id_6ab1338c75d21',
            'delete' => 'SET NULL',
            'update' => 'SET NULL',
            'indexCreate' => true,
        ])
        ->setPrimaryKeys(['id'])
        ->create();
        $this->table('users')
        ->addColumn('id', 'primary', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
        ->addColumn('email', 'string', [
            'nullable' => false,
            'defaultValue' => null,
            'unique' => true,
            'size' => 255,
            'comment' => '',
        ])
        ->addColumn('password_hash', 'string', ['nullable' => false, 'defaultValue' => null, 'size' => 255, 'comment' => ''])
        ->addColumn('first_name', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 100, 'comment' => ''])
        ->addColumn('last_name', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 100, 'comment' => ''])
        ->addColumn('middle_name', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 100, 'comment' => ''])
        ->addColumn('phone', 'string', ['nullable' => true, 'defaultValue' => null, 'size' => 32, 'comment' => ''])
        ->addIndex(['email'], ['name' => 'users_index_email', 'unique' => true])
        ->setPrimaryKeys(['id'])
        ->create();
        $this->table('api_tokens')
        ->addColumn('id', 'primary', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
        ->addColumn('token', 'string', [
            'nullable' => false,
            'defaultValue' => null,
            'unique' => true,
            'size' => 128,
            'comment' => '',
        ])
        ->addColumn('user_id', 'integer', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
        ->addIndex(['token'], ['name' => 'api_tokens_index_token', 'unique' => true])
        ->addIndex(['user_id'], ['name' => 'api_tokens_index_user_id', 'unique' => false])
        ->addForeignKey(['user_id'], 'users', ['id'], [
            'name' => 'api_tokens_foreign_user_id',
            'delete' => 'CASCADE',
            'update' => 'CASCADE',
            'indexCreate' => true,
        ])
        ->setPrimaryKeys(['id'])
        ->create();
        $this->table('budget')
        ->addColumn('created_at', 'datetime', [
            'nullable' => false,
            'defaultValue' => 'CURRENT_TIMESTAMP',
            'withTimezone' => false,
            'comment' => '',
        ])
        ->addColumn('updated_at', 'datetime', [
            'nullable' => true,
            'defaultValue' => null,
            'withTimezone' => false,
            'comment' => '',
        ])
        ->addColumn('id', 'primary', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
        ->addColumn('limit', 'bigInteger', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
        ->addColumn('period_start', 'datetime', [
            'nullable' => false,
            'defaultValue' => null,
            'withTimezone' => false,
            'comment' => '',
        ])
        ->addColumn('period_end', 'datetime', [
            'nullable' => false,
            'defaultValue' => null,
            'withTimezone' => false,
            'comment' => '',
        ])
        ->addColumn('threshold_percent', 'integer', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
        ->addColumn('category_id', 'integer', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->addIndex(['category_id'], ['name' => 'budget_index_category_id_6ab1338c761b7', 'unique' => false])
        ->addForeignKey(['category_id'], 'category', ['id'], [
            'name' => 'budget_foreign_category_id_6ab1338c7627b',
            'delete' => 'SET NULL',
            'update' => 'SET NULL',
            'indexCreate' => true,
        ])
        ->setPrimaryKeys(['id'])
        ->create();
        $this->table('rbac_role_object_scope')
        ->addColumn('id', 'primary', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
        ->addColumn('role', 'string', ['nullable' => false, 'defaultValue' => null, 'size' => 126, 'comment' => ''])
        ->addColumn('resource_type', 'string', ['nullable' => false, 'defaultValue' => null, 'size' => 20, 'comment' => ''])
        ->addColumn('resource_id', 'integer', ['nullable' => false, 'defaultValue' => null, 'comment' => ''])
        ->addIndex(['role', 'resource_type', 'resource_id'], ['name' => 'rbac_role_object_scope_uniq_role_type_id', 'unique' => true])
        ->setPrimaryKeys(['id'])
        ->create();
        $this->table('settings')
        ->addColumn('key', 'string', ['nullable' => false, 'defaultValue' => null, 'size' => 190, 'comment' => ''])
        ->addColumn('value', 'string', ['nullable' => false, 'defaultValue' => null, 'size' => 255, 'comment' => ''])
        ->setPrimaryKeys(['key'])
        ->create();
    }

    public function down(): void
    {
        $this->table('settings')->drop();
        $this->table('rbac_role_object_scope')->drop();
        $this->table('budget')->drop();
        $this->table('api_tokens')->drop();
        $this->table('users')->drop();
        $this->table('transactions')->drop();
        $this->table('category')->drop();
        $this->table('wallet')->drop();
    }
}
