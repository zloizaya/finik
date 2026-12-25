<?php

declare(strict_types=1);

namespace App\Module\Employee\Migration;

use Cycle\Migrations\Migration;

/**
 * Модуль Employee: штатные позиции и штатные единицы.
 */
class OrmDefaultCreateStaffing extends Migration
{
    /** @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null). */
    protected const DATABASE = 'default';

    public function up(): void
    {
        $statements = [
            <<<'SQL'
                CREATE TABLE public.staff_positions (
                    id integer NOT NULL,
                    name character varying(255) NOT NULL,
                    code character varying(64) NOT NULL,
                    department_id integer,
                    salary_min_kopecks integer DEFAULT 0 NOT NULL,
                    salary_max_kopecks integer DEFAULT 0 NOT NULL,
                    rate character varying(8) DEFAULT '1.00' NOT NULL,
                    status character varying(16) DEFAULT 'active' NOT NULL,
                    sort_order integer DEFAULT 0 NOT NULL,
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone,
                    CONSTRAINT staff_positions_status_check CHECK (status IN ('active', 'archived'))
                )
            SQL,
            "CREATE SEQUENCE public.staff_positions_id_seq AS integer START WITH 1 INCREMENT BY 1 NO MINVALUE NO MAXVALUE CACHE 1",
            "ALTER SEQUENCE public.staff_positions_id_seq OWNED BY public.staff_positions.id",
            "ALTER TABLE ONLY public.staff_positions ALTER COLUMN id SET DEFAULT nextval('public.staff_positions_id_seq'::regclass)",
            "ALTER TABLE ONLY public.staff_positions ADD CONSTRAINT staff_positions_pkey PRIMARY KEY (id)",
            "ALTER TABLE ONLY public.staff_positions ADD CONSTRAINT staff_positions_fk_department FOREIGN KEY (department_id) REFERENCES public.departments(id) ON UPDATE CASCADE ON DELETE SET NULL",
            "CREATE UNIQUE INDEX staff_positions_unique_code ON public.staff_positions USING btree (code)",
            "CREATE INDEX staff_positions_index_status_sort ON public.staff_positions USING btree (status, sort_order, id)",

            <<<'SQL'
                CREATE TABLE public.staff_units (
                    id integer NOT NULL,
                    position_id integer NOT NULL,
                    employee_id integer,
                    rate character varying(8) DEFAULT '1.00' NOT NULL,
                    salary_kopecks integer DEFAULT 0 NOT NULL,
                    start_date date NOT NULL,
                    end_date date,
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone,
                    CONSTRAINT staff_units_dates_check CHECK (end_date IS NULL OR end_date >= start_date)
                )
            SQL,
            "CREATE SEQUENCE public.staff_units_id_seq AS integer START WITH 1 INCREMENT BY 1 NO MINVALUE NO MAXVALUE CACHE 1",
            "ALTER SEQUENCE public.staff_units_id_seq OWNED BY public.staff_units.id",
            "ALTER TABLE ONLY public.staff_units ALTER COLUMN id SET DEFAULT nextval('public.staff_units_id_seq'::regclass)",
            "ALTER TABLE ONLY public.staff_units ADD CONSTRAINT staff_units_pkey PRIMARY KEY (id)",
            "ALTER TABLE ONLY public.staff_units ADD CONSTRAINT staff_units_fk_position FOREIGN KEY (position_id) REFERENCES public.staff_positions(id) ON UPDATE CASCADE ON DELETE RESTRICT",
            "ALTER TABLE ONLY public.staff_units ADD CONSTRAINT staff_units_fk_employee FOREIGN KEY (employee_id) REFERENCES public.employees(id) ON UPDATE CASCADE ON DELETE SET NULL",
            "CREATE INDEX staff_units_index_position ON public.staff_units USING btree (position_id)",
            "CREATE INDEX staff_units_index_employee ON public.staff_units USING btree (employee_id)",
            "CREATE UNIQUE INDEX staff_units_active_employee_unique ON public.staff_units USING btree (employee_id) WHERE employee_id IS NOT NULL AND end_date IS NULL",
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }

    public function down(): void
    {
        foreach ([
            'DROP TABLE IF EXISTS public.staff_units CASCADE',
            'DROP TABLE IF EXISTS public.staff_positions CASCADE',
            'DROP SEQUENCE IF EXISTS public.staff_units_id_seq',
            'DROP SEQUENCE IF EXISTS public.staff_positions_id_seq',
        ] as $statement) {
            $this->database()->execute($statement);
        }
    }
}
