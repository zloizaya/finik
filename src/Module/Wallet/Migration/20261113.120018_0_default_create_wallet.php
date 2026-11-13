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

namespace App\Module\Wallet\Migration;

use Cycle\Migrations\Migration;

/**
 * Модуль Wallet: таблицы, индексы и констрейнты.
 *
 * Создаёт все таблицы модуля сразу в финальном виде: колонки, последовательности, PK/CHECK/FK и индексы. Межмодульные FK остаются в модуле-владельце ссылающейся таблицы.
 */
class OrmDefaultCreateWallet extends Migration
{
    /** @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null). */
    protected const DATABASE = 'default';

    public function up(): void
    {
        $statements = [
            <<<'SQL'
                CREATE TABLE public.wallet (
                    created_at timestamp(0) without time zone DEFAULT now() NOT NULL,
                    updated_at timestamp(0) without time zone,
                    id integer NOT NULL,
                    name character varying(255) NOT NULL,
                    currency character varying(3) NOT NULL,
                    is_active boolean NOT NULL,
                    deleted_at timestamp(0) without time zone,
                    legal_entity_id bigint
                )
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.wallet_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.wallet_id_seq OWNED BY public.wallet.id
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.wallet ALTER COLUMN id SET DEFAULT nextval('public.wallet_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.wallet
                    ADD CONSTRAINT wallet_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.wallet
                    ADD CONSTRAINT wallet_foreign_legal_entity_id FOREIGN KEY (legal_entity_id) REFERENCES public.legal_entities(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                CREATE INDEX wallet_index_legal_entity_id ON public.wallet USING btree (legal_entity_id)
            SQL,
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }

    public function down(): void
    {
        $this->database()->execute(<<<'SQL'
            DROP TABLE IF EXISTS public.wallet CASCADE;
            SQL);
    }

}
