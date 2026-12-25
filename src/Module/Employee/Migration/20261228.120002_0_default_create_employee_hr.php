<?php

declare(strict_types=1);

namespace App\Module\Employee\Migration;

use Cycle\Migrations\Migration;

/**
 * Модуль Employee: договоры, приказы и история кадровых событий.
 */
class OrmDefaultCreateEmployeeHr extends Migration
{
    /** @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null). */
    protected const DATABASE = 'default';

    public function up(): void
    {
        $statements = [
            <<<'SQL'
                CREATE TABLE public.hr_orders (
                    id integer NOT NULL,
                    type character varying(16) NOT NULL,
                    number character varying(64) NOT NULL,
                    date date NOT NULL,
                    employee_id integer NOT NULL,
                    payload jsonb DEFAULT '{}'::jsonb NOT NULL,
                    status character varying(16) DEFAULT 'draft' NOT NULL,
                    pdf_attachment_id integer,
                    author_user_id integer,
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone,
                    CONSTRAINT hr_orders_status_check CHECK (status IN ('draft', 'signed', 'cancelled'))
                )
            SQL,
            "CREATE SEQUENCE public.hr_orders_id_seq AS integer START WITH 1 INCREMENT BY 1 NO MINVALUE NO MAXVALUE CACHE 1",
            "ALTER SEQUENCE public.hr_orders_id_seq OWNED BY public.hr_orders.id",
            "ALTER TABLE ONLY public.hr_orders ALTER COLUMN id SET DEFAULT nextval('public.hr_orders_id_seq'::regclass)",
            "ALTER TABLE ONLY public.hr_orders ADD CONSTRAINT hr_orders_pkey PRIMARY KEY (id)",
            "ALTER TABLE ONLY public.hr_orders ADD CONSTRAINT hr_orders_fk_employee FOREIGN KEY (employee_id) REFERENCES public.employees(id) ON UPDATE CASCADE ON DELETE CASCADE",
            "ALTER TABLE ONLY public.hr_orders ADD CONSTRAINT hr_orders_fk_pdf_attachment FOREIGN KEY (pdf_attachment_id) REFERENCES public.attachments(id) ON UPDATE CASCADE ON DELETE SET NULL",
            "ALTER TABLE ONLY public.hr_orders ADD CONSTRAINT hr_orders_fk_author FOREIGN KEY (author_user_id) REFERENCES public.users(id) ON UPDATE CASCADE ON DELETE SET NULL",
            "CREATE INDEX hr_orders_index_employee ON public.hr_orders USING btree (employee_id)",
            "CREATE INDEX hr_orders_index_type_status ON public.hr_orders USING btree (type, status)",

            <<<'SQL'
                CREATE TABLE public.employment_contracts (
                    id integer NOT NULL,
                    employee_id integer NOT NULL,
                    number character varying(64) NOT NULL,
                    type character varying(16) NOT NULL,
                    signed_at date,
                    start_date date NOT NULL,
                    end_date date,
                    position character varying(255) NOT NULL,
                    salary_kopecks integer NOT NULL,
                    probation_months integer DEFAULT 0 NOT NULL,
                    status character varying(16) DEFAULT 'draft' NOT NULL,
                    termination_date date,
                    termination_reason text,
                    order_id integer,
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone,
                    CONSTRAINT employment_contracts_type_check CHECK (type IN ('main', 'part_time', 'contractor')),
                    CONSTRAINT employment_contracts_status_check CHECK (status IN ('draft', 'active', 'terminated')),
                    CONSTRAINT employment_contracts_dates_check CHECK (end_date IS NULL OR end_date >= start_date),
                    CONSTRAINT employment_contracts_salary_check CHECK (salary_kopecks >= 0)
                )
            SQL,
            "CREATE SEQUENCE public.employment_contracts_id_seq AS integer START WITH 1 INCREMENT BY 1 NO MINVALUE NO MAXVALUE CACHE 1",
            "ALTER SEQUENCE public.employment_contracts_id_seq OWNED BY public.employment_contracts.id",
            "ALTER TABLE ONLY public.employment_contracts ALTER COLUMN id SET DEFAULT nextval('public.employment_contracts_id_seq'::regclass)",
            "ALTER TABLE ONLY public.employment_contracts ADD CONSTRAINT employment_contracts_pkey PRIMARY KEY (id)",
            "ALTER TABLE ONLY public.employment_contracts ADD CONSTRAINT employment_contracts_fk_employee FOREIGN KEY (employee_id) REFERENCES public.employees(id) ON UPDATE CASCADE ON DELETE CASCADE",
            "ALTER TABLE ONLY public.employment_contracts ADD CONSTRAINT employment_contracts_fk_order FOREIGN KEY (order_id) REFERENCES public.hr_orders(id) ON UPDATE CASCADE ON DELETE SET NULL",
            "CREATE INDEX employment_contracts_index_employee ON public.employment_contracts USING btree (employee_id)",
            "CREATE UNIQUE INDEX employment_contracts_active_main_unique ON public.employment_contracts USING btree (employee_id) WHERE status = 'active' AND type = 'main'",

            <<<'SQL'
                CREATE TABLE public.employment_contract_amendments (
                    id integer NOT NULL,
                    contract_id integer NOT NULL,
                    number character varying(64) NOT NULL,
                    date date NOT NULL,
                    changes jsonb NOT NULL,
                    reason text,
                    order_id integer,
                    created_at timestamp(0) without time zone NOT NULL
                )
            SQL,
            "CREATE SEQUENCE public.employment_contract_amendments_id_seq AS integer START WITH 1 INCREMENT BY 1 NO MINVALUE NO MAXVALUE CACHE 1",
            "ALTER SEQUENCE public.employment_contract_amendments_id_seq OWNED BY public.employment_contract_amendments.id",
            "ALTER TABLE ONLY public.employment_contract_amendments ALTER COLUMN id SET DEFAULT nextval('public.employment_contract_amendments_id_seq'::regclass)",
            "ALTER TABLE ONLY public.employment_contract_amendments ADD CONSTRAINT employment_contract_amendments_pkey PRIMARY KEY (id)",
            "ALTER TABLE ONLY public.employment_contract_amendments ADD CONSTRAINT employment_contract_amendments_fk_contract FOREIGN KEY (contract_id) REFERENCES public.employment_contracts(id) ON UPDATE CASCADE ON DELETE CASCADE",
            "ALTER TABLE ONLY public.employment_contract_amendments ADD CONSTRAINT employment_contract_amendments_fk_order FOREIGN KEY (order_id) REFERENCES public.hr_orders(id) ON UPDATE CASCADE ON DELETE SET NULL",
            "CREATE INDEX employment_contract_amendments_index_contract ON public.employment_contract_amendments USING btree (contract_id)",

            <<<'SQL'
                CREATE TABLE public.employee_history (
                    id integer NOT NULL,
                    employee_id integer NOT NULL,
                    event_type character varying(64) NOT NULL,
                    event_date date NOT NULL,
                    from_value jsonb,
                    to_value jsonb,
                    order_id integer,
                    author_user_id integer,
                    created_at timestamp(0) without time zone NOT NULL
                )
            SQL,
            "CREATE SEQUENCE public.employee_history_id_seq AS integer START WITH 1 INCREMENT BY 1 NO MINVALUE NO MAXVALUE CACHE 1",
            "ALTER SEQUENCE public.employee_history_id_seq OWNED BY public.employee_history.id",
            "ALTER TABLE ONLY public.employee_history ALTER COLUMN id SET DEFAULT nextval('public.employee_history_id_seq'::regclass)",
            "ALTER TABLE ONLY public.employee_history ADD CONSTRAINT employee_history_pkey PRIMARY KEY (id)",
            "ALTER TABLE ONLY public.employee_history ADD CONSTRAINT employee_history_fk_employee FOREIGN KEY (employee_id) REFERENCES public.employees(id) ON UPDATE CASCADE ON DELETE CASCADE",
            "ALTER TABLE ONLY public.employee_history ADD CONSTRAINT employee_history_fk_order FOREIGN KEY (order_id) REFERENCES public.hr_orders(id) ON UPDATE CASCADE ON DELETE SET NULL",
            "ALTER TABLE ONLY public.employee_history ADD CONSTRAINT employee_history_fk_author FOREIGN KEY (author_user_id) REFERENCES public.users(id) ON UPDATE CASCADE ON DELETE SET NULL",
            "CREATE INDEX employee_history_index_employee_date ON public.employee_history USING btree (employee_id, event_date, id)",
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }

    public function down(): void
    {
        $statements = [
            'DROP TABLE IF EXISTS public.employee_history CASCADE',
            'DROP TABLE IF EXISTS public.employment_contract_amendments CASCADE',
            'DROP TABLE IF EXISTS public.employment_contracts CASCADE',
            'DROP TABLE IF EXISTS public.hr_orders CASCADE',
            'DROP SEQUENCE IF EXISTS public.employee_history_id_seq',
            'DROP SEQUENCE IF EXISTS public.employment_contract_amendments_id_seq',
            'DROP SEQUENCE IF EXISTS public.employment_contracts_id_seq',
            'DROP SEQUENCE IF EXISTS public.hr_orders_id_seq',
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }
}
