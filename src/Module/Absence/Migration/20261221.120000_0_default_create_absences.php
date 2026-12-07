<?php

declare(strict_types=1);

namespace App\Module\Absence\Migration;

use App\Module\Absence\Domain\ValueObject\AbsenceTypeDefaults;
use Cycle\Migrations\Migration;

/**
 * Модуль Absence: справочник типов и отсутствия сотрудников.
 *
 * Миграция сразу создаёт базовые типы (`vacation`, `sick_leave`, `other`),
 * чтобы production-окружение получило рабочий справочник без запуска
 * dev/test-команды `db:seed`. Повторный запуск безопасен: `ON CONFLICT (code)`.
 */
class OrmDefaultCreateAbsences extends Migration
{
    /** @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null). */
    protected const DATABASE = 'default';

    public function up(): void
    {
        $statements = [
            <<<'SQL'
                CREATE TABLE public.absence_types (
                    id integer NOT NULL,
                    name character varying(128) NOT NULL,
                    code character varying(32) NOT NULL,
                    color character varying(16) DEFAULT '#9E9E9E' NOT NULL,
                    is_active boolean DEFAULT true NOT NULL,
                    sort_order integer DEFAULT 0 NOT NULL,
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone
                )
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.absence_types_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.absence_types_id_seq OWNED BY public.absence_types.id
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.absence_types ALTER COLUMN id SET DEFAULT nextval('public.absence_types_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.absence_types
                    ADD CONSTRAINT absence_types_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX absence_types_unique_code ON public.absence_types USING btree (code)
            SQL,
            <<<'SQL'
                CREATE INDEX absence_types_index_active_sort ON public.absence_types USING btree (is_active, sort_order, id)
            SQL,
            <<<'SQL'
                CREATE TABLE public.absences (
                    id integer NOT NULL,
                    user_id integer NOT NULL,
                    type_id integer NOT NULL,
                    start_date date NOT NULL,
                    end_date date NOT NULL,
                    comment text,
                    created_by_user_id integer,
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone,
                    deleted_at timestamp(0) without time zone,
                    CONSTRAINT absences_date_range_check CHECK ((end_date >= start_date))
                )
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.absences_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.absences_id_seq OWNED BY public.absences.id
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.absences ALTER COLUMN id SET DEFAULT nextval('public.absences_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.absences
                    ADD CONSTRAINT absences_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.absences
                    ADD CONSTRAINT absences_fk_user FOREIGN KEY (user_id) REFERENCES public.users(id) ON UPDATE CASCADE ON DELETE CASCADE
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.absences
                    ADD CONSTRAINT absences_fk_type FOREIGN KEY (type_id) REFERENCES public.absence_types(id) ON UPDATE CASCADE ON DELETE RESTRICT
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.absences
                    ADD CONSTRAINT absences_fk_created_by FOREIGN KEY (created_by_user_id) REFERENCES public.users(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                CREATE INDEX absences_index_user_period ON public.absences USING btree (user_id, start_date, end_date)
            SQL,
            <<<'SQL'
                CREATE INDEX absences_index_type_id ON public.absences USING btree (type_id)
            SQL,
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }

        foreach (AbsenceTypeDefaults::definitions() as $definition) {
            $this->database()->execute(
                <<<'SQL'
                    INSERT INTO public.absence_types (name, code, color, sort_order, is_active, created_at)
                    VALUES (:name, :code, :color, :sortOrder, true, CURRENT_TIMESTAMP)
                    ON CONFLICT (code) DO NOTHING
                SQL,
                [
                    'name' => $definition['name'],
                    'code' => $definition['code'],
                    'color' => $definition['color'],
                    'sortOrder' => $definition['sortOrder'],
                ],
            );
        }
    }

    public function down(): void
    {
        $statements = [
            'DROP TABLE IF EXISTS public.absences CASCADE',
            'DROP TABLE IF EXISTS public.absence_types CASCADE',
            'DROP SEQUENCE IF EXISTS public.absences_id_seq',
            'DROP SEQUENCE IF EXISTS public.absence_types_id_seq',
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }
}
