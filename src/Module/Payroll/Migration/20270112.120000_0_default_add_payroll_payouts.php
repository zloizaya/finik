<?php

declare(strict_types=1);

namespace App\Module\Payroll\Migration;

use Cycle\Migrations\Migration;

class OrmDefaultAddPayrollPayouts extends Migration
{
    /**
     * @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null).
     * @psalm-suppress MissingClassConstType
     */
    protected const DATABASE = 'default';

    public function up(): void
    {
        $statements = [
            // paid_amount для всех четырёх видов начислений
            'ALTER TABLE public.payroll_payments ADD COLUMN IF NOT EXISTS paid_amount bigint DEFAULT 0 NOT NULL',
            'ALTER TABLE public.vacation_calculations ADD COLUMN IF NOT EXISTS paid_amount bigint DEFAULT 0 NOT NULL',
            'ALTER TABLE public.employee_benefits ADD COLUMN IF NOT EXISTS paid_amount bigint DEFAULT 0 NOT NULL',
            'ALTER TABLE public.severance_calculations ADD COLUMN IF NOT EXISTS paid_amount bigint DEFAULT 0 NOT NULL',
            'ALTER TABLE public.payroll_payments DROP CONSTRAINT IF EXISTS payroll_payments_paid_amount_nonnegative_check',
            'ALTER TABLE public.payroll_payments ADD CONSTRAINT payroll_payments_paid_amount_nonnegative_check CHECK (paid_amount >= 0)',
            'ALTER TABLE public.vacation_calculations DROP CONSTRAINT IF EXISTS vacation_calculations_paid_amount_nonnegative_check',
            'ALTER TABLE public.vacation_calculations ADD CONSTRAINT vacation_calculations_paid_amount_nonnegative_check CHECK (paid_amount >= 0)',
            'ALTER TABLE public.employee_benefits DROP CONSTRAINT IF EXISTS employee_benefits_paid_amount_nonnegative_check',
            'ALTER TABLE public.employee_benefits ADD CONSTRAINT employee_benefits_paid_amount_nonnegative_check CHECK (paid_amount >= 0)',
            'ALTER TABLE public.severance_calculations DROP CONSTRAINT IF EXISTS severance_calculations_paid_amount_nonnegative_check',
            'ALTER TABLE public.severance_calculations ADD CONSTRAINT severance_calculations_paid_amount_nonnegative_check CHECK (paid_amount >= 0)',

            // статус partially_paid для draft-начислений
            'ALTER TABLE public.vacation_calculations DROP CONSTRAINT IF EXISTS vacation_calculations_status_check',
            <<<'SQL'
                ALTER TABLE public.vacation_calculations
                    ADD CONSTRAINT vacation_calculations_status_check
                    CHECK (status IN ('draft', 'approved', 'paid', 'cancelled', 'partially_paid'))
            SQL,
            'ALTER TABLE public.employee_benefits DROP CONSTRAINT IF EXISTS employee_benefits_status_check',
            <<<'SQL'
                ALTER TABLE public.employee_benefits
                    ADD CONSTRAINT employee_benefits_status_check
                    CHECK (status IN ('draft', 'approved', 'paid', 'cancelled', 'partially_paid'))
            SQL,
            'ALTER TABLE public.severance_calculations DROP CONSTRAINT IF EXISTS severance_calculations_status_check',
            <<<'SQL'
                ALTER TABLE public.severance_calculations
                    ADD CONSTRAINT severance_calculations_status_check
                    CHECK (status IN ('draft', 'approved', 'paid', 'cancelled', 'partially_paid'))
            SQL,

            // реестр выплат
            <<<'SQL'
                CREATE TABLE IF NOT EXISTS public.payroll_payouts (
                    id integer NOT NULL,
                    employee_id bigint NOT NULL,
                    source_type varchar(32) NOT NULL,
                    source_id bigint NOT NULL,
                    amount bigint NOT NULL,
                    paid_at date NOT NULL,
                    wallet_id bigint,
                    transaction_id bigint,
                    created_at timestamp(0) DEFAULT CURRENT_TIMESTAMP NOT NULL
                )
            SQL,
            <<<'SQL'
                CREATE SEQUENCE IF NOT EXISTS public.payroll_payouts_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            'ALTER SEQUENCE public.payroll_payouts_id_seq OWNED BY public.payroll_payouts.id',
            "ALTER TABLE ONLY public.payroll_payouts ALTER COLUMN id SET DEFAULT nextval('public.payroll_payouts_id_seq'::regclass)",
            'ALTER TABLE ONLY public.payroll_payouts DROP CONSTRAINT IF EXISTS payroll_payouts_pkey',
            'ALTER TABLE ONLY public.payroll_payouts ADD CONSTRAINT payroll_payouts_pkey PRIMARY KEY (id)',
            'ALTER TABLE ONLY public.payroll_payouts DROP CONSTRAINT IF EXISTS payroll_payouts_amount_positive_check',
            'ALTER TABLE ONLY public.payroll_payouts ADD CONSTRAINT payroll_payouts_amount_positive_check CHECK (amount > 0)',
            'ALTER TABLE ONLY public.payroll_payouts DROP CONSTRAINT IF EXISTS payroll_payouts_source_type_check',
            <<<'SQL'
                ALTER TABLE ONLY public.payroll_payouts
                    ADD CONSTRAINT payroll_payouts_source_type_check
                    CHECK (source_type IN ('payroll', 'vacation', 'benefit', 'severance'))
            SQL,
            'ALTER TABLE ONLY public.payroll_payouts DROP CONSTRAINT IF EXISTS payroll_payouts_fk_employee',
            'ALTER TABLE ONLY public.payroll_payouts ADD CONSTRAINT payroll_payouts_fk_employee FOREIGN KEY (employee_id) REFERENCES public.employees(id) ON UPDATE CASCADE ON DELETE CASCADE',
            'ALTER TABLE ONLY public.payroll_payouts DROP CONSTRAINT IF EXISTS payroll_payouts_fk_wallet',
            'ALTER TABLE ONLY public.payroll_payouts ADD CONSTRAINT payroll_payouts_fk_wallet FOREIGN KEY (wallet_id) REFERENCES public.wallet(id) ON UPDATE CASCADE ON DELETE SET NULL',
            'ALTER TABLE ONLY public.payroll_payouts DROP CONSTRAINT IF EXISTS payroll_payouts_fk_transaction',
            'ALTER TABLE ONLY public.payroll_payouts ADD CONSTRAINT payroll_payouts_fk_transaction FOREIGN KEY (transaction_id) REFERENCES public.transactions(id) ON UPDATE CASCADE ON DELETE SET NULL',
            'CREATE INDEX IF NOT EXISTS payroll_payouts_index_employee_paid_at ON public.payroll_payouts USING btree (employee_id, paid_at)',
            'CREATE INDEX IF NOT EXISTS payroll_payouts_index_source ON public.payroll_payouts USING btree (source_type, source_id)',

            // бэкфилл существующих полных выплат
            <<<'SQL'
                INSERT INTO public.payroll_payouts (employee_id, source_type, source_id, amount, paid_at, wallet_id, transaction_id, created_at)
                SELECT p.employee_id,
                       'payroll',
                       p.id,
                       COALESCE(p.payable_amount, GREATEST(p.net_amount - COALESCE(p.deduction_amount, 0), 0)),
                       COALESCE(p.paid_at, p.created_at::date),
                       p.wallet_id,
                       p.transaction_id,
                       p.created_at
                FROM public.payroll_payments p
                WHERE p.status = 'paid'
                  AND p.paid_amount = 0
                  AND COALESCE(p.payable_amount, GREATEST(p.net_amount - COALESCE(p.deduction_amount, 0), 0)) > 0
                  AND NOT EXISTS (
                      SELECT 1 FROM public.payroll_payouts pp
                      WHERE pp.source_type = 'payroll' AND pp.source_id = p.id
                  )
            SQL,
            <<<'SQL'
                INSERT INTO public.payroll_payouts (employee_id, source_type, source_id, amount, paid_at, wallet_id, transaction_id, created_at)
                SELECT v.employee_id,
                       'vacation',
                       v.id,
                       COALESCE(v.payable_amount, GREATEST(v.net_amount - COALESCE(v.deduction_amount, 0), 0)),
                       COALESCE(v.paid_at, v.created_at::date),
                       v.wallet_id,
                       v.transaction_id,
                       v.created_at
                FROM public.vacation_calculations v
                WHERE v.status = 'paid'
                  AND v.paid_amount = 0
                  AND COALESCE(v.payable_amount, GREATEST(v.net_amount - COALESCE(v.deduction_amount, 0), 0)) > 0
                  AND NOT EXISTS (
                      SELECT 1 FROM public.payroll_payouts pp
                      WHERE pp.source_type = 'vacation' AND pp.source_id = v.id
                  )
            SQL,
            <<<'SQL'
                INSERT INTO public.payroll_payouts (employee_id, source_type, source_id, amount, paid_at, wallet_id, transaction_id, created_at)
                SELECT b.employee_id,
                       'benefit',
                       b.id,
                       COALESCE(b.payable_amount, GREATEST(b.net_amount - COALESCE(b.deduction_amount, 0), 0)),
                       COALESCE(b.paid_at, b.created_at::date),
                       b.wallet_id,
                       b.transaction_id,
                       b.created_at
                FROM public.employee_benefits b
                WHERE b.status = 'paid'
                  AND b.paid_amount = 0
                  AND COALESCE(b.payable_amount, GREATEST(b.net_amount - COALESCE(b.deduction_amount, 0), 0)) > 0
                  AND NOT EXISTS (
                      SELECT 1 FROM public.payroll_payouts pp
                      WHERE pp.source_type = 'benefit' AND pp.source_id = b.id
                  )
            SQL,
            <<<'SQL'
                INSERT INTO public.payroll_payouts (employee_id, source_type, source_id, amount, paid_at, wallet_id, transaction_id, created_at)
                SELECT s.employee_id,
                       'severance',
                       s.id,
                       COALESCE(s.payable_amount, GREATEST(s.net_amount - COALESCE(s.deduction_amount, 0), 0)),
                       COALESCE(s.paid_at, s.created_at::date),
                       s.wallet_id,
                       s.transaction_id,
                       s.created_at
                FROM public.severance_calculations s
                WHERE s.status = 'paid'
                  AND s.paid_amount = 0
                  AND COALESCE(s.payable_amount, GREATEST(s.net_amount - COALESCE(s.deduction_amount, 0), 0)) > 0
                  AND NOT EXISTS (
                      SELECT 1 FROM public.payroll_payouts pp
                      WHERE pp.source_type = 'severance' AND pp.source_id = s.id
                  )
            SQL,
            <<<'SQL'
                UPDATE public.payroll_payments
                SET paid_amount = COALESCE(payable_amount, GREATEST(net_amount - COALESCE(deduction_amount, 0), 0))
                WHERE status = 'paid' AND paid_amount = 0
            SQL,
            <<<'SQL'
                UPDATE public.vacation_calculations
                SET paid_amount = COALESCE(payable_amount, GREATEST(net_amount - COALESCE(deduction_amount, 0), 0))
                WHERE status = 'paid' AND paid_amount = 0
            SQL,
            <<<'SQL'
                UPDATE public.employee_benefits
                SET paid_amount = COALESCE(payable_amount, GREATEST(net_amount - COALESCE(deduction_amount, 0), 0))
                WHERE status = 'paid' AND paid_amount = 0
            SQL,
            <<<'SQL'
                UPDATE public.severance_calculations
                SET paid_amount = COALESCE(payable_amount, GREATEST(net_amount - COALESCE(deduction_amount, 0), 0))
                WHERE status = 'paid' AND paid_amount = 0
            SQL,
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }

    public function down(): void
    {
        $statements = [
            'DROP TABLE IF EXISTS public.payroll_payouts CASCADE',
            'DROP SEQUENCE IF EXISTS public.payroll_payouts_id_seq',
            'ALTER TABLE public.payroll_payments DROP CONSTRAINT IF EXISTS payroll_payments_paid_amount_nonnegative_check',
            'ALTER TABLE public.vacation_calculations DROP CONSTRAINT IF EXISTS vacation_calculations_paid_amount_nonnegative_check',
            'ALTER TABLE public.employee_benefits DROP CONSTRAINT IF EXISTS employee_benefits_paid_amount_nonnegative_check',
            'ALTER TABLE public.severance_calculations DROP CONSTRAINT IF EXISTS severance_calculations_paid_amount_nonnegative_check',
            'ALTER TABLE public.payroll_payments DROP COLUMN IF EXISTS paid_amount',
            'ALTER TABLE public.vacation_calculations DROP COLUMN IF EXISTS paid_amount',
            'ALTER TABLE public.employee_benefits DROP COLUMN IF EXISTS paid_amount',
            'ALTER TABLE public.severance_calculations DROP COLUMN IF EXISTS paid_amount',
            'ALTER TABLE public.vacation_calculations DROP CONSTRAINT IF EXISTS vacation_calculations_status_check',
            "ALTER TABLE public.vacation_calculations ADD CONSTRAINT vacation_calculations_status_check CHECK (status IN ('draft', 'approved', 'paid', 'cancelled'))",
            'ALTER TABLE public.employee_benefits DROP CONSTRAINT IF EXISTS employee_benefits_status_check',
            "ALTER TABLE public.employee_benefits ADD CONSTRAINT employee_benefits_status_check CHECK (status IN ('draft', 'approved', 'paid', 'cancelled'))",
            'ALTER TABLE public.severance_calculations DROP CONSTRAINT IF EXISTS severance_calculations_status_check',
            "ALTER TABLE public.severance_calculations ADD CONSTRAINT severance_calculations_status_check CHECK (status IN ('draft', 'approved', 'paid', 'cancelled'))",
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }
}
