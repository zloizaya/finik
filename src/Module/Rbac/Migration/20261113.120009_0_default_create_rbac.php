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

namespace App\Module\Rbac\Migration;

use Cycle\Migrations\Migration;

/**
 * Модуль Rbac: таблицы, индексы и констрейнты.
 *
 * Создаёт все таблицы модуля сразу в финальном виде: колонки, последовательности, PK/CHECK/FK и индексы. Межмодульные FK остаются в модуле-владельце ссылающейся таблицы.
 */
class OrmDefaultCreateRbac extends Migration
{
    /** @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null). */
    protected const DATABASE = 'default';

    public function up(): void
    {
        $statements = [
            <<<'SQL'
                CREATE TABLE public.rbac_role_object_scope (
                    id integer NOT NULL,
                    role character varying(126) NOT NULL,
                    resource_type character varying(20) NOT NULL,
                    resource_id integer NOT NULL
                )
            SQL,
            <<<'SQL'
                CREATE TABLE public.yii_rbac_assignment (
                    item_name character varying(126) NOT NULL,
                    user_id character varying(126) NOT NULL,
                    created_at integer NOT NULL
                )
            SQL,
            <<<'SQL'
                CREATE TABLE public.yii_rbac_item (
                    name character varying(126) NOT NULL,
                    type character varying(10) NOT NULL,
                    description character varying(191),
                    rule_name character varying(64),
                    created_at integer NOT NULL,
                    updated_at integer NOT NULL
                )
            SQL,
            <<<'SQL'
                CREATE TABLE public.yii_rbac_item_child (
                    parent character varying(126) NOT NULL,
                    child character varying(126) NOT NULL
                )
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.rbac_role_object_scope_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.rbac_role_object_scope_id_seq OWNED BY public.rbac_role_object_scope.id
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.rbac_role_object_scope ALTER COLUMN id SET DEFAULT nextval('public.rbac_role_object_scope_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.rbac_role_object_scope
                    ADD CONSTRAINT rbac_role_object_scope_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.yii_rbac_assignment
                    ADD CONSTRAINT yii_rbac_assignment_pkey PRIMARY KEY (item_name, user_id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.yii_rbac_item_child
                    ADD CONSTRAINT yii_rbac_item_child_pkey PRIMARY KEY (parent, child)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.yii_rbac_item
                    ADD CONSTRAINT yii_rbac_item_pkey PRIMARY KEY (name)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.yii_rbac_item_child
                    ADD CONSTRAINT "fk-yii_rbac_item_child-child" FOREIGN KEY (child) REFERENCES public.yii_rbac_item(name) ON UPDATE CASCADE ON DELETE CASCADE
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.yii_rbac_item_child
                    ADD CONSTRAINT "fk-yii_rbac_item_child-parent" FOREIGN KEY (parent) REFERENCES public.yii_rbac_item(name) ON UPDATE CASCADE ON DELETE CASCADE
            SQL,
            <<<'SQL'
                CREATE INDEX "idx-yii_rbac_item-type" ON public.yii_rbac_item USING btree (type)
            SQL,
            <<<'SQL'
                CREATE INDEX "idx-yii_rbac_item_child-child" ON public.yii_rbac_item_child USING btree (child)
            SQL,
            <<<'SQL'
                CREATE INDEX "idx-yii_rbac_item_child-parent" ON public.yii_rbac_item_child USING btree (parent)
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX rbac_role_object_scope_uniq_role_type_id ON public.rbac_role_object_scope USING btree (role, resource_type, resource_id)
            SQL,
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }

    public function down(): void
    {
        $this->database()->execute(<<<'SQL'
            DROP TABLE IF EXISTS public.yii_rbac_item_child, public.yii_rbac_item, public.yii_rbac_assignment, public.rbac_role_object_scope CASCADE;
            SQL);
    }

}
