<?php

declare(strict_types=1);

namespace App\Module\Payroll\Migration;

use Cycle\Migrations\Migration;

class OrmDefaultAddPayrollDealKpi extends Migration
{
    /**
     * @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null).
     * @psalm-suppress MissingClassConstType
     */
    protected const DATABASE = 'default';

    public function up(): void
    {
        $statements = [
            'ALTER TABLE public.employee_payroll_profiles ADD COLUMN IF NOT EXISTS deal_kpi_rate_bps integer DEFAULT 0 NOT NULL',
            'ALTER TABLE ONLY public.employee_payroll_profiles DROP CONSTRAINT IF EXISTS employee_payroll_profiles_deal_kpi_rate_check',
            'ALTER TABLE ONLY public.employee_payroll_profiles ADD CONSTRAINT employee_payroll_profiles_deal_kpi_rate_check CHECK (deal_kpi_rate_bps BETWEEN 0 AND 10000)',
        ];
        foreach ($statements as $sql) {
            $this->database()->execute($sql);
        }
    }

    public function down(): void
    {
        $statements = [
            'ALTER TABLE ONLY public.employee_payroll_profiles DROP CONSTRAINT IF EXISTS employee_payroll_profiles_deal_kpi_rate_check',
            'ALTER TABLE public.employee_payroll_profiles DROP COLUMN IF EXISTS deal_kpi_rate_bps',
        ];
        foreach ($statements as $sql) {
            $this->database()->execute($sql);
        }
    }
}
