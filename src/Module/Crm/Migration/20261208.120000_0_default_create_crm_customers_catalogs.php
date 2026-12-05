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

namespace App\Module\Crm\Migration;

use Cycle\Migrations\Migration;

/**
 * Архив покупателей и каталогов amoCRM.
 *
 * @psalm-suppress UnusedClass
 */
final class OrmDefaultCreateCrmCustomersCatalogsMigration extends Migration
{
    /** @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null). */
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->database()->execute(<<<'SQL'
            CREATE TABLE public.crm_customers (
                id integer NOT NULL,
                account_id character varying(64) NOT NULL,
                amo_customer_id character varying(64) NOT NULL,
                name character varying(255),
                counterparty_id integer,
                raw_payload jsonb NOT NULL,
                created_at timestamp(0) without time zone NOT NULL,
                updated_at timestamp(0) without time zone
            )
        SQL);
        $this->database()->execute(<<<'SQL'
            CREATE SEQUENCE public.crm_customers_id_seq
                AS integer
                START WITH 1
                INCREMENT BY 1
                NO MINVALUE
                NO MAXVALUE
                CACHE 1
        SQL);
        $this->database()->execute(<<<'SQL'
            ALTER SEQUENCE public.crm_customers_id_seq OWNED BY public.crm_customers.id
        SQL);
        $this->database()->execute(<<<'SQL'
            ALTER TABLE ONLY public.crm_customers ALTER COLUMN id SET DEFAULT nextval('public.crm_customers_id_seq'::regclass)
        SQL);
        $this->database()->execute(<<<'SQL'
            ALTER TABLE ONLY public.crm_customers ADD CONSTRAINT crm_customers_pkey PRIMARY KEY (id)
        SQL);
        $this->database()->execute(<<<'SQL'
            CREATE UNIQUE INDEX crm_customers_account_customer_unique ON public.crm_customers (account_id, amo_customer_id)
        SQL);

        $this->database()->execute(<<<'SQL'
            CREATE TABLE public.crm_catalogs (
                id integer NOT NULL,
                account_id character varying(64) NOT NULL,
                amo_catalog_id character varying(64) NOT NULL,
                name character varying(255),
                type character varying(32),
                raw_payload jsonb NOT NULL,
                created_at timestamp(0) without time zone NOT NULL,
                updated_at timestamp(0) without time zone
            )
        SQL);
        $this->database()->execute(<<<'SQL'
            CREATE SEQUENCE public.crm_catalogs_id_seq
                AS integer
                START WITH 1
                INCREMENT BY 1
                NO MINVALUE
                NO MAXVALUE
                CACHE 1
        SQL);
        $this->database()->execute(<<<'SQL'
            ALTER SEQUENCE public.crm_catalogs_id_seq OWNED BY public.crm_catalogs.id
        SQL);
        $this->database()->execute(<<<'SQL'
            ALTER TABLE ONLY public.crm_catalogs ALTER COLUMN id SET DEFAULT nextval('public.crm_catalogs_id_seq'::regclass)
        SQL);
        $this->database()->execute(<<<'SQL'
            ALTER TABLE ONLY public.crm_catalogs ADD CONSTRAINT crm_catalogs_pkey PRIMARY KEY (id)
        SQL);
        $this->database()->execute(<<<'SQL'
            CREATE UNIQUE INDEX crm_catalogs_account_catalog_unique ON public.crm_catalogs (account_id, amo_catalog_id)
        SQL);
    }

    public function down(): void
    {
        $this->database()->execute(<<<'SQL'
            DROP TABLE IF EXISTS public.crm_catalogs CASCADE
        SQL);
        $this->database()->execute(<<<'SQL'
            DROP TABLE IF EXISTS public.crm_customers CASCADE
        SQL);
    }
}
