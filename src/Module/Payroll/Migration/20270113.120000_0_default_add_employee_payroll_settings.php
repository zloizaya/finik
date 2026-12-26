<?php

declare(strict_types=1);

namespace App\Module\Payroll\Migration;

use Cycle\Migrations\Migration;

class OrmDefaultAddEmployeePayrollSettings extends Migration
{
    /**
     * @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null).
     * @psalm-suppress MissingClassConstType
     */
    protected const DATABASE = 'default';

    public function up(): void
    {
        $statements = [
            "ALTER TABLE public.employees ADD COLUMN IF NOT EXISTS ndfl_payer varchar(16) DEFAULT 'company' NOT NULL",
            "ALTER TABLE public.employees ADD COLUMN IF NOT EXISTS payout_frequency varchar(16) DEFAULT 'monthly' NOT NULL",
            'ALTER TABLE public.employees ADD COLUMN IF NOT EXISTS payment_day_2 integer DEFAULT NULL',
            'ALTER TABLE public.employees ADD COLUMN IF NOT EXISTS payment_weekday integer DEFAULT NULL',
            'ALTER TABLE ONLY public.employees DROP CONSTRAINT IF EXISTS employees_ndfl_payer_check',
            "ALTER TABLE ONLY public.employees ADD CONSTRAINT employees_ndfl_payer_check CHECK (ndfl_payer IN ('company', 'employee'))",
            'ALTER TABLE ONLY public.employees DROP CONSTRAINT IF EXISTS employees_payout_frequency_check',
            "ALTER TABLE ONLY public.employees ADD CONSTRAINT employees_payout_frequency_check CHECK (payout_frequency IN ('monthly', 'twice_monthly', 'weekly'))",
            'ALTER TABLE ONLY public.employees DROP CONSTRAINT IF EXISTS employees_payment_day_2_check',
            'ALTER TABLE ONLY public.employees ADD CONSTRAINT employees_payment_day_2_check CHECK (payment_day_2 IS NULL OR (payment_day_2 BETWEEN 1 AND 31))',
            'ALTER TABLE ONLY public.employees DROP CONSTRAINT IF EXISTS employees_payment_weekday_check',
            'ALTER TABLE ONLY public.employees ADD CONSTRAINT employees_payment_weekday_check CHECK (payment_weekday IS NULL OR (payment_weekday BETWEEN 1 AND 7))',
        ];
        foreach ($statements as $sql) {
            $this->database()->execute($sql);
        }
    }

    public function down(): void
    {
        $statements = [
            'ALTER TABLE ONLY public.employees DROP CONSTRAINT IF EXISTS employees_ndfl_payer_check',
            'ALTER TABLE ONLY public.employees DROP CONSTRAINT IF EXISTS employees_payout_frequency_check',
            'ALTER TABLE ONLY public.employees DROP CONSTRAINT IF EXISTS employees_payment_day_2_check',
            'ALTER TABLE ONLY public.employees DROP CONSTRAINT IF EXISTS employees_payment_weekday_check',
            'ALTER TABLE public.employees DROP COLUMN IF EXISTS payment_weekday',
            'ALTER TABLE public.employees DROP COLUMN IF EXISTS payment_day_2',
            'ALTER TABLE public.employees DROP COLUMN IF EXISTS payout_frequency',
            'ALTER TABLE public.employees DROP COLUMN IF EXISTS ndfl_payer',
        ];
        foreach ($statements as $sql) {
            $this->database()->execute($sql);
        }
    }
}
