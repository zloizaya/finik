<?php

declare(strict_types=1);

namespace App\Module\Deal\Migration;

use Cycle\Migrations\Migration;

/**
 * Обобщение пользовательских полей: общие определения и значения по сущностям.
 *
 * `deal_custom_fields` переименовывается в `custom_field_definitions`,
 * получает `entity_type` (deal/contact/counterparty); уникальность code/name
 * становится per-entity. Значения сделок сохраняются в прежней таблице,
 * добавляются таблицы значений контактов и контрагентов.
 */
class OrmDefaultGeneralizeCustomFields extends Migration
{
    /** @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null). */
    protected const DATABASE = 'default';

    public function up(): void
    {
        $statements = [
            // Определения: общая таблица с типом сущности.
            'ALTER TABLE public.deal_custom_fields RENAME TO custom_field_definitions',
            "ALTER TABLE public.custom_field_definitions ADD COLUMN entity_type character varying(32) DEFAULT 'deal'::character varying NOT NULL",
            'DROP INDEX IF EXISTS public.deal_custom_fields_unique_code',
            'DROP INDEX IF EXISTS public.deal_custom_fields_unique_name',
            'CREATE UNIQUE INDEX custom_field_definitions_unique_code ON public.custom_field_definitions USING btree (entity_type, code)',
            'CREATE UNIQUE INDEX custom_field_definitions_unique_name ON public.custom_field_definitions USING btree (entity_type, lower((name)::text))',
            'DROP INDEX IF EXISTS public.deal_custom_fields_index_active_sort',
            'CREATE INDEX custom_field_definitions_index_active_sort ON public.custom_field_definitions USING btree (entity_type, is_active, sort_order, id)',
            'ALTER INDEX public.deal_custom_fields_index_archived_at RENAME TO custom_field_definitions_index_archived_at',
            'ALTER INDEX public.deal_custom_fields_index_created_by RENAME TO custom_field_definitions_index_created_by',
            'ALTER SEQUENCE public.deal_custom_fields_id_seq RENAME TO custom_field_definitions_id_seq',
            'ALTER SEQUENCE public.custom_field_definitions_id_seq OWNED BY public.custom_field_definitions.id',
            "ALTER TABLE ONLY public.custom_field_definitions ALTER COLUMN id SET DEFAULT nextval('public.custom_field_definitions_id_seq'::regclass)",

            // Значения контактов.
            <<<'SQL'
                CREATE TABLE public.contact_custom_field_values (
                    id integer NOT NULL,
                    field_id integer NOT NULL,
                    contact_id integer NOT NULL,
                    value_text text,
                    value_number bigint,
                    value_decimal numeric(20,6),
                    value_boolean boolean,
                    value_date date,
                    value_datetime timestamp(0) with time zone,
                    value_json jsonb,
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone
                )
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.contact_custom_field_values_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            'ALTER SEQUENCE public.contact_custom_field_values_id_seq OWNED BY public.contact_custom_field_values.id',
            "ALTER TABLE ONLY public.contact_custom_field_values ALTER COLUMN id SET DEFAULT nextval('public.contact_custom_field_values_id_seq'::regclass)",
            'ALTER TABLE ONLY public.contact_custom_field_values ADD CONSTRAINT contact_custom_field_values_pkey PRIMARY KEY (id)',
            'ALTER TABLE ONLY public.contact_custom_field_values ADD CONSTRAINT contact_custom_field_values_fk_field FOREIGN KEY (field_id) REFERENCES public.custom_field_definitions(id) ON UPDATE CASCADE ON DELETE CASCADE',
            'ALTER TABLE ONLY public.contact_custom_field_values ADD CONSTRAINT contact_custom_field_values_fk_contact FOREIGN KEY (contact_id) REFERENCES public.contacts(id) ON UPDATE CASCADE ON DELETE CASCADE',
            'CREATE UNIQUE INDEX contact_custom_field_values_unique_field_contact ON public.contact_custom_field_values USING btree (field_id, contact_id)',
            'CREATE INDEX contact_custom_field_values_index_field_id ON public.contact_custom_field_values USING btree (field_id)',
            'CREATE INDEX contact_custom_field_values_index_contact_id ON public.contact_custom_field_values USING btree (contact_id)',

            // Значения контрагентов.
            <<<'SQL'
                CREATE TABLE public.counterparty_custom_field_values (
                    id integer NOT NULL,
                    field_id integer NOT NULL,
                    counterparty_id integer NOT NULL,
                    value_text text,
                    value_number bigint,
                    value_decimal numeric(20,6),
                    value_boolean boolean,
                    value_date date,
                    value_datetime timestamp(0) with time zone,
                    value_json jsonb,
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone
                )
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.counterparty_custom_field_values_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            'ALTER SEQUENCE public.counterparty_custom_field_values_id_seq OWNED BY public.counterparty_custom_field_values.id',
            "ALTER TABLE ONLY public.counterparty_custom_field_values ALTER COLUMN id SET DEFAULT nextval('public.counterparty_custom_field_values_id_seq'::regclass)",
            'ALTER TABLE ONLY public.counterparty_custom_field_values ADD CONSTRAINT counterparty_custom_field_values_pkey PRIMARY KEY (id)',
            'ALTER TABLE ONLY public.counterparty_custom_field_values ADD CONSTRAINT counterparty_custom_field_values_fk_field FOREIGN KEY (field_id) REFERENCES public.custom_field_definitions(id) ON UPDATE CASCADE ON DELETE CASCADE',
            'ALTER TABLE ONLY public.counterparty_custom_field_values ADD CONSTRAINT counterparty_custom_field_values_fk_counterparty FOREIGN KEY (counterparty_id) REFERENCES public.counterparties(id) ON UPDATE CASCADE ON DELETE CASCADE',
            'CREATE UNIQUE INDEX counterparty_custom_field_values_unique_field_counterparty ON public.counterparty_custom_field_values USING btree (field_id, counterparty_id)',
            'CREATE INDEX counterparty_custom_field_values_index_field_id ON public.counterparty_custom_field_values USING btree (field_id)',
            'CREATE INDEX counterparty_custom_field_values_index_counterparty_id ON public.counterparty_custom_field_values USING btree (counterparty_id)',
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }

    public function down(): void
    {
        $statements = [
            'DROP TABLE IF EXISTS public.counterparty_custom_field_values CASCADE',
            'DROP TABLE IF EXISTS public.contact_custom_field_values CASCADE',

            // Обратно к таблице только для сделок. Старая схема не умеет
            // хранить entity_type, поэтому определения контактов/контрагентов
            // при откате удаляются (их значения уже удалены выше).
            "DELETE FROM public.custom_field_definitions WHERE entity_type <> 'deal'",
            'ALTER TABLE public.custom_field_definitions RENAME TO deal_custom_fields',
            'ALTER SEQUENCE public.custom_field_definitions_id_seq RENAME TO deal_custom_fields_id_seq',
            'ALTER SEQUENCE public.deal_custom_fields_id_seq OWNED BY public.deal_custom_fields.id',
            "ALTER TABLE ONLY public.deal_custom_fields ALTER COLUMN id SET DEFAULT nextval('public.deal_custom_fields_id_seq'::regclass)",
            'DROP INDEX IF EXISTS public.custom_field_definitions_unique_code',
            'DROP INDEX IF EXISTS public.custom_field_definitions_unique_name',
            'DROP INDEX IF EXISTS public.custom_field_definitions_index_active_sort',
            'CREATE UNIQUE INDEX deal_custom_fields_unique_code ON public.deal_custom_fields USING btree (code)',
            'CREATE UNIQUE INDEX deal_custom_fields_unique_name ON public.deal_custom_fields USING btree (lower((name)::text))',
            'CREATE INDEX deal_custom_fields_index_active_sort ON public.deal_custom_fields USING btree (is_active, sort_order, id)',
            'ALTER INDEX public.custom_field_definitions_index_archived_at RENAME TO deal_custom_fields_index_archived_at',
            'ALTER INDEX public.custom_field_definitions_index_created_by RENAME TO deal_custom_fields_index_created_by',
            'ALTER TABLE public.deal_custom_fields DROP COLUMN entity_type',
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }
}
