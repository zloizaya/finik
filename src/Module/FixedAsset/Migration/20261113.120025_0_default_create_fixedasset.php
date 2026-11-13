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

namespace App\Module\FixedAsset\Migration;

use Cycle\Migrations\Migration;

/**
 * Модуль FixedAsset: таблицы, индексы и констрейнты.
 *
 * Создаёт все таблицы модуля сразу в финальном виде: колонки, последовательности, PK/CHECK/FK и индексы. Межмодульные FK остаются в модуле-владельце ссылающейся таблицы.
 */
class OrmDefaultCreateFixedAsset extends Migration
{
    /** @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null). */
    protected const DATABASE = 'default';

    public function up(): void
    {
        $statements = [
            <<<'SQL'
                CREATE TABLE public.asset_depreciation_entries (
                    id integer NOT NULL,
                    asset_id integer NOT NULL,
                    period_start date NOT NULL,
                    period_end date NOT NULL,
                    amount bigint NOT NULL,
                    created_at timestamp(0) without time zone NOT NULL
                )
            SQL,
            <<<'SQL'
                CREATE TABLE public.fixed_assets (
                    id integer NOT NULL,
                    name character varying(255) NOT NULL,
                    inventory_number character varying(255) NOT NULL,
                    acquired_at date NOT NULL,
                    initial_cost bigint NOT NULL,
                    residual_value bigint DEFAULT 0 NOT NULL,
                    useful_life_months integer NOT NULL,
                    depreciation_method character varying(255) DEFAULT 'linear'::character varying NOT NULL,
                    status character varying(255) DEFAULT 'active'::character varying NOT NULL,
                    accumulated_depreciation bigint DEFAULT 0 NOT NULL,
                    disposed_at date,
                    wallet_id integer,
                    category_id integer,
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone,
                    deleted_at timestamp(0) without time zone,
                    project_id bigint,
                    legal_entity_id bigint,
                    department_id bigint,
                    CONSTRAINT fixed_assets_accumulated_depreciation_nonnegative_check CHECK ((accumulated_depreciation >= 0)),
                    CONSTRAINT fixed_assets_initial_cost_nonnegative_check CHECK ((initial_cost >= 0)),
                    CONSTRAINT fixed_assets_residual_value_nonnegative_check CHECK ((residual_value >= 0)),
                    CONSTRAINT fixed_assets_useful_life_months_positive_check CHECK ((useful_life_months > 0))
                )
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.asset_depreciation_entries_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.fixed_assets_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.asset_depreciation_entries_id_seq OWNED BY public.asset_depreciation_entries.id
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.fixed_assets_id_seq OWNED BY public.fixed_assets.id
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.asset_depreciation_entries ALTER COLUMN id SET DEFAULT nextval('public.asset_depreciation_entries_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.fixed_assets ALTER COLUMN id SET DEFAULT nextval('public.fixed_assets_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.asset_depreciation_entries
                    ADD CONSTRAINT asset_depreciation_entries_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.fixed_assets
                    ADD CONSTRAINT fixed_assets_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.asset_depreciation_entries
                    ADD CONSTRAINT asset_depreciation_foreign_asset_id FOREIGN KEY (asset_id) REFERENCES public.fixed_assets(id) ON UPDATE CASCADE ON DELETE CASCADE
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.fixed_assets
                    ADD CONSTRAINT fixed_assets_fk_department FOREIGN KEY (department_id) REFERENCES public.departments(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.fixed_assets
                    ADD CONSTRAINT fixed_assets_foreign_category_id FOREIGN KEY (category_id) REFERENCES public.category(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.fixed_assets
                    ADD CONSTRAINT fixed_assets_foreign_legal_entity_id FOREIGN KEY (legal_entity_id) REFERENCES public.legal_entities(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.fixed_assets
                    ADD CONSTRAINT fixed_assets_foreign_project_id FOREIGN KEY (project_id) REFERENCES public.projects(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.fixed_assets
                    ADD CONSTRAINT fixed_assets_foreign_wallet_id FOREIGN KEY (wallet_id) REFERENCES public.wallet(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                CREATE INDEX asset_depreciation_entries_index_asset_id_6aca62e9b2fc3 ON public.asset_depreciation_entries USING btree (asset_id)
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX asset_depreciation_uniq_asset_period ON public.asset_depreciation_entries USING btree (asset_id, period_start)
            SQL,
            <<<'SQL'
                CREATE INDEX fixed_assets_index_category_id_6aca62e9a1ced ON public.fixed_assets USING btree (category_id)
            SQL,
            <<<'SQL'
                CREATE INDEX fixed_assets_index_department_id ON public.fixed_assets USING btree (department_id)
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX fixed_assets_index_inventory_number ON public.fixed_assets USING btree (inventory_number)
            SQL,
            <<<'SQL'
                CREATE INDEX fixed_assets_index_legal_entity_id ON public.fixed_assets USING btree (legal_entity_id)
            SQL,
            <<<'SQL'
                CREATE INDEX fixed_assets_index_project_id ON public.fixed_assets USING btree (project_id)
            SQL,
            <<<'SQL'
                CREATE INDEX fixed_assets_index_status_acquired ON public.fixed_assets USING btree (status, acquired_at)
            SQL,
            <<<'SQL'
                CREATE INDEX fixed_assets_index_wallet ON public.fixed_assets USING btree (wallet_id)
            SQL,
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }

    public function down(): void
    {
        $this->database()->execute(<<<'SQL'
            DROP TABLE IF EXISTS public.fixed_assets, public.asset_depreciation_entries CASCADE;
            SQL);
    }

}
