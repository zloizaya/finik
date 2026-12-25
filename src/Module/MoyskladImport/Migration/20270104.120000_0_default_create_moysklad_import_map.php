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

namespace App\Module\MoyskladImport\Migration;

use Cycle\Migrations\Migration;

/**
 * Карта соответствий импорта из МойСклад: entity_type + moysklad_id → finik_id и hash снимка.
 */
class OrmDefaultCreateMoyskladImportMap extends Migration
{
    /** @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null). */
    protected const DATABASE = 'default';

    public function up(): void
    {
        $statements = [
            <<<'SQL'
CREATE TABLE public.moysklad_import_map (
    id integer NOT NULL,
    entity_type character varying(64) NOT NULL,
    moysklad_id character varying(128) NOT NULL,
    finik_id bigint,
    hash character varying(64) NOT NULL,
    synced_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone NOT NULL,
    updated_at timestamp(0) without time zone
)
SQL,
            <<<'SQL'
CREATE SEQUENCE public.moysklad_import_map_id_seq
    AS integer
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
SQL,
            <<<'SQL'
ALTER SEQUENCE public.moysklad_import_map_id_seq OWNED BY public.moysklad_import_map.id
SQL,
            <<<'SQL'
ALTER TABLE ONLY public.moysklad_import_map ALTER COLUMN id SET DEFAULT nextval('public.moysklad_import_map_id_seq'::regclass)
SQL,
            <<<'SQL'
ALTER TABLE ONLY public.moysklad_import_map
    ADD CONSTRAINT moysklad_import_map_pkey PRIMARY KEY (id)
SQL,
            <<<'SQL'
CREATE UNIQUE INDEX moysklad_import_map_unique ON public.moysklad_import_map USING btree (entity_type, moysklad_id)
SQL,
            <<<'SQL'
CREATE INDEX moysklad_import_map_finik_idx ON public.moysklad_import_map USING btree (entity_type, finik_id)
SQL,
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }

    public function down(): void
    {
        $this->database()->execute('DROP TABLE IF EXISTS public.moysklad_import_map CASCADE');
        $this->database()->execute('DROP SEQUENCE IF EXISTS public.moysklad_import_map_id_seq');
    }
}
