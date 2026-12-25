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

namespace App\Module\Transaction\Migration;

use Cycle\Migrations\Migration;

/**
 * Transaction: удаляет управленческие статьи и ссылку `transactions.article_id`.
 *
 * Миграция идемпотентна: повторное выполнение безопасно. Категории и
 * остальные аналитики (товар, сотрудник) не затрагиваются.
 */
class OrmDefaultDropArticle extends Migration
{
    /** @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null). */
    protected const DATABASE = 'default';

    public function up(): void
    {
        $statements = [
            <<<'SQL'
                ALTER TABLE public.transactions DROP CONSTRAINT IF EXISTS transactions_fk_article
            SQL,
            <<<'SQL'
                DROP INDEX IF EXISTS public.transactions_index_article_id
            SQL,
            <<<'SQL'
                ALTER TABLE public.transactions DROP COLUMN IF EXISTS article_id
            SQL,
            <<<'SQL'
                DROP TABLE IF EXISTS public.articles CASCADE
            SQL,
            <<<'SQL'
                DROP SEQUENCE IF EXISTS public.articles_id_seq
            SQL,
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }

    public function down(): void
    {
        $statements = [
            <<<'SQL'
                CREATE TABLE public.articles (
                    id integer NOT NULL,
                    name character varying(255) NOT NULL,
                    type character varying(16) NOT NULL,
                    category_id bigint,
                    is_active boolean DEFAULT true NOT NULL,
                    description text,
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone,
                    deleted_at timestamp(0) without time zone,
                    CONSTRAINT articles_check_type CHECK (type IN ('income', 'expense'))
                )
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.articles_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.articles_id_seq OWNED BY public.articles.id
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.articles ALTER COLUMN id SET DEFAULT nextval('public.articles_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.articles
                    ADD CONSTRAINT articles_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.articles
                    ADD CONSTRAINT articles_fk_category FOREIGN KEY (category_id) REFERENCES public.category(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                CREATE INDEX articles_index_category_id ON public.articles USING btree (category_id)
            SQL,
            <<<'SQL'
                CREATE INDEX articles_index_is_active ON public.articles USING btree (is_active)
            SQL,
            <<<'SQL'
                CREATE INDEX articles_index_type ON public.articles USING btree (type)
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX articles_unique_name_type ON public.articles USING btree (lower((name)::text), type)
            SQL,
            <<<'SQL'
                ALTER TABLE public.transactions ADD COLUMN IF NOT EXISTS article_id bigint
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.transactions
                    ADD CONSTRAINT transactions_fk_article FOREIGN KEY (article_id) REFERENCES public.articles(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                CREATE INDEX IF NOT EXISTS transactions_index_article_id ON public.transactions USING btree (article_id)
            SQL,
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }
}
