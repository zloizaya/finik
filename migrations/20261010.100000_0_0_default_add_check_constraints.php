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

/**
 * CHECK-констрейнты знаковых и неотрицательных сумм.
 *
 * Конвенция знака `transactions.amount` (держалась только сервисами):
 * income > 0, expense > 0 (положительный), transfer — исходящая нога
 * отрицательная, входящая положительная, поэтому `<> 0`. Прочие денежные
 * поля — неотрицательные; курс ЦБ — строго положительный; порог бюджета
 * — процент 0..100. БД — последний рубеж против прямых импортов
 * (1С, банк-синк) и ошибок сервисов.
 *
 * Перед добавлением данные проверены SELECT-ами — нарушений нет.
 * `down()` удаляет констрейнты по именам (IF EXISTS — повторный откат
 * безопасен).
 */
class OrmDefaultAddCheckConstraints extends Migration
{
    public function up(): void
    {
        $this->database()->execute(<<<'SQL'
            ALTER TABLE transactions ADD CONSTRAINT transactions_amount_sign_check
                CHECK (
                    (type = 'income' AND amount > 0)
                 OR (type = 'expense' AND amount > 0)
                 OR (type = 'transfer' AND amount <> 0)
                )
            SQL);

        $this->database()->execute('ALTER TABLE invoices ADD CONSTRAINT invoices_amount_nonnegative_check CHECK (amount >= 0)');
        $this->database()->execute('ALTER TABLE invoices ADD CONSTRAINT invoices_paid_amount_nonnegative_check CHECK (paid_amount >= 0)');

        $this->database()->execute('ALTER TABLE payroll_payments ADD CONSTRAINT payroll_payments_gross_amount_nonnegative_check CHECK (gross_amount >= 0)');
        $this->database()->execute('ALTER TABLE payroll_payments ADD CONSTRAINT payroll_payments_ndfl_nonnegative_check CHECK (ndfl >= 0)');
        $this->database()->execute('ALTER TABLE payroll_payments ADD CONSTRAINT payroll_payments_contributions_nonnegative_check CHECK (contributions >= 0)');
        $this->database()->execute('ALTER TABLE payroll_payments ADD CONSTRAINT payroll_payments_net_amount_nonnegative_check CHECK (net_amount >= 0)');

        $this->database()->execute('ALTER TABLE fixed_assets ADD CONSTRAINT fixed_assets_initial_cost_nonnegative_check CHECK (initial_cost >= 0)');
        $this->database()->execute('ALTER TABLE fixed_assets ADD CONSTRAINT fixed_assets_residual_value_nonnegative_check CHECK (residual_value >= 0)');
        $this->database()->execute('ALTER TABLE fixed_assets ADD CONSTRAINT fixed_assets_accumulated_depreciation_nonnegative_check CHECK (accumulated_depreciation >= 0)');
        $this->database()->execute('ALTER TABLE fixed_assets ADD CONSTRAINT fixed_assets_useful_life_months_positive_check CHECK (useful_life_months > 0)');

        $this->database()->execute('ALTER TABLE budget_plans ADD CONSTRAINT budget_plans_amount_nonnegative_check CHECK (amount >= 0)');

        $this->database()->execute('ALTER TABLE scheduled_payments ADD CONSTRAINT scheduled_payments_amount_nonnegative_check CHECK (amount >= 0)');

        $this->database()->execute('ALTER TABLE currency_rates ADD CONSTRAINT currency_rates_rate_positive_check CHECK (rate > 0)');

        $this->database()->execute('ALTER TABLE budget ADD CONSTRAINT budget_threshold_percent_range_check CHECK (threshold_percent >= 0 AND threshold_percent <= 100)');
    }

    public function down(): void
    {
        $this->database()->execute('ALTER TABLE transactions DROP CONSTRAINT IF EXISTS transactions_amount_sign_check');
        $this->database()->execute('ALTER TABLE invoices DROP CONSTRAINT IF EXISTS invoices_amount_nonnegative_check');
        $this->database()->execute('ALTER TABLE invoices DROP CONSTRAINT IF EXISTS invoices_paid_amount_nonnegative_check');
        $this->database()->execute('ALTER TABLE payroll_payments DROP CONSTRAINT IF EXISTS payroll_payments_gross_amount_nonnegative_check');
        $this->database()->execute('ALTER TABLE payroll_payments DROP CONSTRAINT IF EXISTS payroll_payments_ndfl_nonnegative_check');
        $this->database()->execute('ALTER TABLE payroll_payments DROP CONSTRAINT IF EXISTS payroll_payments_contributions_nonnegative_check');
        $this->database()->execute('ALTER TABLE payroll_payments DROP CONSTRAINT IF EXISTS payroll_payments_net_amount_nonnegative_check');
        $this->database()->execute('ALTER TABLE fixed_assets DROP CONSTRAINT IF EXISTS fixed_assets_initial_cost_nonnegative_check');
        $this->database()->execute('ALTER TABLE fixed_assets DROP CONSTRAINT IF EXISTS fixed_assets_residual_value_nonnegative_check');
        $this->database()->execute('ALTER TABLE fixed_assets DROP CONSTRAINT IF EXISTS fixed_assets_accumulated_depreciation_nonnegative_check');
        $this->database()->execute('ALTER TABLE fixed_assets DROP CONSTRAINT IF EXISTS fixed_assets_useful_life_months_positive_check');
        $this->database()->execute('ALTER TABLE budget_plans DROP CONSTRAINT IF EXISTS budget_plans_amount_nonnegative_check');
        $this->database()->execute('ALTER TABLE scheduled_payments DROP CONSTRAINT IF EXISTS scheduled_payments_amount_nonnegative_check');
        $this->database()->execute('ALTER TABLE currency_rates DROP CONSTRAINT IF EXISTS currency_rates_rate_positive_check');
        $this->database()->execute('ALTER TABLE budget DROP CONSTRAINT IF EXISTS budget_threshold_percent_range_check');
    }
}
