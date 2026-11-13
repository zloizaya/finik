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

namespace App\Module\PaymentExecution\Migration;

use Cycle\Migrations\Migration;

/**
 * Модуль PaymentExecution: таблицы, индексы и констрейнты.
 *
 * Создаёт все таблицы модуля сразу в финальном виде: колонки, последовательности, PK/CHECK/FK и индексы. Межмодульные FK остаются в модуле-владельце ссылающейся таблицы.
 */
class OrmDefaultCreatePaymentExecution extends Migration
{
    /** @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null). */
    protected const DATABASE = 'default';

    public function up(): void
    {
        $statements = [
            <<<'SQL'
                CREATE TABLE public.payment_exports (
                    id integer NOT NULL,
                    payment_submission_id bigint NOT NULL,
                    file_name character varying(255) NOT NULL,
                    mime_type character varying(120) DEFAULT 'text/plain'::character varying NOT NULL,
                    content text NOT NULL,
                    created_by bigint NOT NULL,
                    created_at timestamp(0) without time zone NOT NULL
                )
            SQL,
            <<<'SQL'
                CREATE TABLE public.payment_submissions (
                    id integer NOT NULL,
                    payment_request_id bigint NOT NULL,
                    channel character varying(32) NOT NULL,
                    status character varying(32) DEFAULT 'pending_signature'::character varying NOT NULL,
                    external_id character varying(128),
                    export_id bigint,
                    message text,
                    payload text,
                    created_by bigint NOT NULL,
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone
                )
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.payment_exports_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.payment_submissions_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.payment_exports_id_seq OWNED BY public.payment_exports.id
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.payment_submissions_id_seq OWNED BY public.payment_submissions.id
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.payment_exports ALTER COLUMN id SET DEFAULT nextval('public.payment_exports_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.payment_submissions ALTER COLUMN id SET DEFAULT nextval('public.payment_submissions_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.payment_exports
                    ADD CONSTRAINT payment_exports_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.payment_submissions
                    ADD CONSTRAINT payment_submissions_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.payment_exports
                    ADD CONSTRAINT payment_exports_fk_created_by FOREIGN KEY (created_by) REFERENCES public.users(id) ON UPDATE CASCADE ON DELETE CASCADE
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.payment_exports
                    ADD CONSTRAINT payment_exports_fk_payment_submission FOREIGN KEY (payment_submission_id) REFERENCES public.payment_submissions(id) ON UPDATE CASCADE ON DELETE CASCADE
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.payment_submissions
                    ADD CONSTRAINT payment_submissions_fk_created_by FOREIGN KEY (created_by) REFERENCES public.users(id) ON UPDATE CASCADE ON DELETE CASCADE
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.payment_submissions
                    ADD CONSTRAINT payment_submissions_fk_payment_request FOREIGN KEY (payment_request_id) REFERENCES public.payment_requests(id) ON UPDATE CASCADE ON DELETE CASCADE
            SQL,
            <<<'SQL'
                CREATE INDEX "8fd549a63fa98271b6b416b6c009a4f9" ON public.payment_submissions USING btree (payment_request_id)
            SQL,
            <<<'SQL'
                CREATE INDEX payment_exports_index_created_by_6ace7885dc49c ON public.payment_exports USING btree (created_by)
            SQL,
            <<<'SQL'
                CREATE INDEX payment_exports_index_submission ON public.payment_exports USING btree (payment_submission_id)
            SQL,
            <<<'SQL'
                CREATE INDEX payment_submissions_index_created_by_6ace7885550b4 ON public.payment_submissions USING btree (created_by)
            SQL,
            <<<'SQL'
                CREATE INDEX payment_submissions_index_external_id ON public.payment_submissions USING btree (external_id)
            SQL,
            <<<'SQL'
                CREATE INDEX payment_submissions_index_request_created ON public.payment_submissions USING btree (payment_request_id, created_at)
            SQL,
            <<<'SQL'
                CREATE INDEX payment_submissions_index_status ON public.payment_submissions USING btree (status)
            SQL,
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }

    public function down(): void
    {
        $this->database()->execute(<<<'SQL'
            DROP TABLE IF EXISTS public.payment_submissions, public.payment_exports CASCADE;
            SQL);
    }

}
