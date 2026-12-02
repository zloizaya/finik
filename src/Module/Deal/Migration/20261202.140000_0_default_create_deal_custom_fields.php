<?php

declare(strict_types=1);

namespace App\Module\Deal\Migration;

use Cycle\Migrations\Migration;

/**
 * Пользовательские поля сделок (PR1): определения и значения.
 *
 * Значения хранятся в типизированных колонках; деньги — целые копейки.
 * Системные поля `deals` не меняются.
 */
class OrmDefaultCreateDealCustomFields extends Migration
{
    /** @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null). */
    protected const DATABASE = 'default';

    public function up(): void
    {
        $statements = [
            <<<'SQL'
                CREATE TABLE public.deal_custom_fields (
                    id integer NOT NULL,
                    code character varying(64) NOT NULL,
                    name character varying(255) NOT NULL,
                    type character varying(32) NOT NULL,
                    description text,
                    options jsonb,
                    default_value jsonb,
                    is_required boolean DEFAULT false NOT NULL,
                    is_active boolean DEFAULT true NOT NULL,
                    show_in_card boolean DEFAULT true NOT NULL,
                    show_in_form boolean DEFAULT true NOT NULL,
                    sort_order integer DEFAULT 0 NOT NULL,
                    archived_at timestamp(0) without time zone,
                    created_by_user_id bigint,
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone
                )
            SQL,
            <<<'SQL'
                CREATE TABLE public.deal_custom_field_values (
                    id integer NOT NULL,
                    field_id integer NOT NULL,
                    deal_id integer NOT NULL,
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
                CREATE SEQUENCE public.deal_custom_fields_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.deal_custom_field_values_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.deal_custom_fields_id_seq OWNED BY public.deal_custom_fields.id
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.deal_custom_field_values_id_seq OWNED BY public.deal_custom_field_values.id
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.deal_custom_fields
                    ALTER COLUMN id SET DEFAULT nextval('public.deal_custom_fields_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.deal_custom_field_values
                    ALTER COLUMN id SET DEFAULT nextval('public.deal_custom_field_values_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.deal_custom_fields
                    ADD CONSTRAINT deal_custom_fields_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.deal_custom_field_values
                    ADD CONSTRAINT deal_custom_field_values_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX deal_custom_fields_unique_code ON public.deal_custom_fields USING btree (code)
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX deal_custom_fields_unique_name ON public.deal_custom_fields USING btree (lower((name)::text))
            SQL,
            <<<'SQL'
                CREATE INDEX deal_custom_fields_index_active_sort ON public.deal_custom_fields USING btree (is_active, sort_order, id)
            SQL,
            <<<'SQL'
                CREATE INDEX deal_custom_fields_index_archived_at ON public.deal_custom_fields USING btree (archived_at)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.deal_custom_fields
                    ADD CONSTRAINT deal_custom_fields_fk_created_by FOREIGN KEY (created_by_user_id) REFERENCES public.users(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                CREATE INDEX deal_custom_fields_index_created_by ON public.deal_custom_fields USING btree (created_by_user_id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.deal_custom_field_values
                    ADD CONSTRAINT deal_custom_field_values_fk_field FOREIGN KEY (field_id) REFERENCES public.deal_custom_fields(id) ON UPDATE CASCADE ON DELETE CASCADE
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.deal_custom_field_values
                    ADD CONSTRAINT deal_custom_field_values_fk_deal FOREIGN KEY (deal_id) REFERENCES public.deals(id) ON UPDATE CASCADE ON DELETE CASCADE
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX deal_custom_field_values_unique_field_deal ON public.deal_custom_field_values USING btree (field_id, deal_id)
            SQL,
            <<<'SQL'
                CREATE INDEX deal_custom_field_values_index_field_id ON public.deal_custom_field_values USING btree (field_id)
            SQL,
            <<<'SQL'
                CREATE INDEX deal_custom_field_values_index_deal_id ON public.deal_custom_field_values USING btree (deal_id)
            SQL,
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }

    public function down(): void
    {
        // Значения ссылаются на определения, поэтому удаляем их первыми.
        $this->database()->execute('DROP TABLE IF EXISTS public.deal_custom_field_values CASCADE');
        $this->database()->execute('DROP TABLE IF EXISTS public.deal_custom_fields CASCADE');
    }
}
