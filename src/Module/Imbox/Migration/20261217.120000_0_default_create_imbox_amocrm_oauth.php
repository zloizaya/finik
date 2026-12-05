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

namespace App\Module\Imbox\Migration;

use Cycle\Migrations\Migration;

/**
 * OAuth-токены amoCRM для Imbox (отдельно от долгоживущего токена миграции).
 */
class OrmDefaultCreateImboxAmocrmOauthMigration extends Migration
{
    /** @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null). */
    protected const DATABASE = 'default';

    public function up(): void
    {
        foreach ($this->statements() as $statement) {
            $this->database()->execute($statement);
        }
    }

    public function down(): void
    {
        $this->database()->execute('DROP TABLE IF EXISTS public.imbox_amocrm_oauth_tokens CASCADE;');
    }

    /**
     * @return list<non-empty-string>
     */
    private function statements(): array
    {
        return [
            <<<'SQL'
                CREATE TABLE public.imbox_amocrm_oauth_tokens (
                    id integer NOT NULL,
                    account_id character varying(64),
                    subdomain character varying(255),
                    access_token_encrypted text,
                    refresh_token_encrypted text,
                    token_mask character varying(32),
                    scopes text,
                    access_expires_at timestamp(0) without time zone,
                    state_hash character varying(64),
                    state_expires_at timestamp(0) without time zone,
                    status character varying(16) NOT NULL DEFAULT 'disconnected',
                    last_error text,
                    created_by bigint,
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone
                )
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.imbox_amocrm_oauth_tokens_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.imbox_amocrm_oauth_tokens_id_seq OWNED BY public.imbox_amocrm_oauth_tokens.id
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.imbox_amocrm_oauth_tokens
                    ALTER COLUMN id SET DEFAULT nextval('public.imbox_amocrm_oauth_tokens_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.imbox_amocrm_oauth_tokens
                    ADD CONSTRAINT imbox_amocrm_oauth_tokens_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                CREATE INDEX imbox_amocrm_oauth_tokens_index_status
                    ON public.imbox_amocrm_oauth_tokens USING btree (status)
            SQL,
            <<<'SQL'
                CREATE INDEX imbox_amocrm_oauth_tokens_index_state_hash
                    ON public.imbox_amocrm_oauth_tokens USING btree (state_hash)
            SQL,
        ];
    }
}
