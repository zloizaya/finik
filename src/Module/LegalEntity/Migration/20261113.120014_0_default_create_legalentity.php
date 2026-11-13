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

namespace App\Module\LegalEntity\Migration;

use Cycle\Migrations\Migration;

/**
 * Модуль LegalEntity: таблицы, индексы и констрейнты.
 *
 * Создаёт все таблицы модуля сразу в финальном виде: колонки, последовательности, PK/CHECK/FK и индексы. Межмодульные FK остаются в модуле-владельце ссылающейся таблицы.
 */
class OrmDefaultCreateLegalEntity extends Migration
{
    /** @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null). */
    protected const DATABASE = 'default';

    public function up(): void
    {
        $statements = [
            <<<'SQL'
                CREATE TABLE public.legal_entities (
                    id integer NOT NULL,
                    name character varying(255) NOT NULL,
                    inn character varying(12),
                    kpp character varying(9),
                    ogrn character varying(15),
                    tax_regime character varying(20) DEFAULT 'usn_income'::character varying NOT NULL,
                    tax_rate integer,
                    region character varying(20),
                    currency character varying(3) DEFAULT 'RUB'::character varying NOT NULL,
                    is_active boolean DEFAULT true NOT NULL,
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone,
                    bank_account character varying(34),
                    bank_bik character varying(9),
                    bank_name character varying(255)
                )
            SQL,
            <<<'SQL'
                CREATE TABLE public.user_legal_entity_access (
                    id integer NOT NULL,
                    user_id bigint NOT NULL,
                    legal_entity_id bigint NOT NULL
                )
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.legal_entities_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.user_legal_entity_access_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.legal_entities_id_seq OWNED BY public.legal_entities.id
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.user_legal_entity_access_id_seq OWNED BY public.user_legal_entity_access.id
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.legal_entities ALTER COLUMN id SET DEFAULT nextval('public.legal_entities_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.user_legal_entity_access ALTER COLUMN id SET DEFAULT nextval('public.user_legal_entity_access_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.legal_entities
                    ADD CONSTRAINT legal_entities_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.user_legal_entity_access
                    ADD CONSTRAINT user_legal_entity_access_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.user_legal_entity_access
                    ADD CONSTRAINT user_legal_entity_access_foreign_legal_entity_id FOREIGN KEY (legal_entity_id) REFERENCES public.legal_entities(id) ON UPDATE CASCADE ON DELETE CASCADE
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.user_legal_entity_access
                    ADD CONSTRAINT user_legal_entity_access_foreign_user_id FOREIGN KEY (user_id) REFERENCES public.users(id) ON UPDATE CASCADE ON DELETE CASCADE
            SQL,
            <<<'SQL'
                CREATE INDEX c5e449d2053b77e1aa0503ec7f28b9b0 ON public.user_legal_entity_access USING btree (legal_entity_id)
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX u_legal_entities_inn ON public.legal_entities USING btree (inn)
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX u_legal_entities_name ON public.legal_entities USING btree (name)
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX u_user_legal_entity_access_user_entity ON public.user_legal_entity_access USING btree (user_id, legal_entity_id)
            SQL,
            <<<'SQL'
                CREATE INDEX user_legal_entity_access_index_user_id_6aca62f4c3c31 ON public.user_legal_entity_access USING btree (user_id)
            SQL,
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }

        // Обязательная reference-запись для demo/тестов: юрлицо «Основное».
        $this->database()->execute(
            "INSERT INTO legal_entities (name, tax_regime, currency, is_active, created_at)"
            . " VALUES ('Основное', 'usn_income', 'RUB', true, NOW())"
            . " ON CONFLICT DO NOTHING",
        );
    }

    public function down(): void
    {
        $this->database()->execute(<<<'SQL'
            DROP TABLE IF EXISTS public.user_legal_entity_access, public.legal_entities CASCADE;
            SQL);
    }

}
