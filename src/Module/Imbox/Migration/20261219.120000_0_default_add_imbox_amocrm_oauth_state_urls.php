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
 * Redirect/frontend URL, сохранённые вместе с OAuth state Imbox.
 */
class OrmDefaultAddImboxAmocrmOauthStateUrlsMigration extends Migration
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
        $this->database()->execute(<<<'SQL'
            ALTER TABLE public.imbox_amocrm_oauth_tokens
                DROP COLUMN IF EXISTS redirect_uri,
                DROP COLUMN IF EXISTS state_redirect_uri,
                DROP COLUMN IF EXISTS state_frontend_url;
            SQL);
    }

    /**
     * @return list<non-empty-string>
     */
    private function statements(): array
    {
        return [
            <<<'SQL'
                ALTER TABLE public.imbox_amocrm_oauth_tokens
                    ADD COLUMN redirect_uri character varying(2048),
                    ADD COLUMN state_redirect_uri character varying(2048),
                    ADD COLUMN state_frontend_url character varying(2048)
            SQL,
        ];
    }
}
