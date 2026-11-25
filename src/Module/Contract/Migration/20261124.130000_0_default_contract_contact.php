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

namespace App\Module\Contract\Migration;

use Cycle\Migrations\Migration;

/**
 * Контактное лицо договора и опциональный контрагент.
 *
 * Договор можно заключить с контрагентом, контактом или обоими. При наличии
 * обоих контрагент остаётся основным получателем, контакт — контактным лицом.
 */
class OrmDefaultContractContact extends Migration
{
    /** @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null). */
    protected const DATABASE = 'default';

    public function up(): void
    {
        $statements = [
            <<<'SQL'
                ALTER TABLE public.contracts ADD COLUMN contact_id bigint
            SQL,
            <<<'SQL'
                ALTER TABLE public.contracts ALTER COLUMN counterparty_id DROP NOT NULL
            SQL,
            <<<'SQL'
                ALTER TABLE public.contracts DROP CONSTRAINT contracts_foreign_counterparty_id
            SQL,
            <<<'SQL'
                ALTER TABLE public.contracts
                    ADD CONSTRAINT contracts_foreign_counterparty_id FOREIGN KEY (counterparty_id) REFERENCES public.counterparties(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                ALTER TABLE public.contracts
                    ADD CONSTRAINT contracts_foreign_contact_id FOREIGN KEY (contact_id) REFERENCES public.contacts(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                CREATE INDEX contracts_index_contact_id ON public.contracts USING btree (contact_id)
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX contracts_index_contact_number ON public.contracts USING btree (contact_id, number) WHERE counterparty_id IS NULL
            SQL,
            <<<'SQL'
                ALTER TABLE public.contracts
                    ADD CONSTRAINT contracts_check_recipient CHECK (counterparty_id IS NOT NULL OR contact_id IS NOT NULL)
            SQL,
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }

    public function down(): void
    {
        $statements = [
            'DROP INDEX IF EXISTS public.contracts_index_contact_number',
            'DROP INDEX IF EXISTS public.contracts_index_contact_id',
            'ALTER TABLE public.contracts DROP CONSTRAINT IF EXISTS contracts_check_recipient',
            'ALTER TABLE public.contracts DROP CONSTRAINT IF EXISTS contracts_foreign_contact_id',
            'ALTER TABLE public.contracts DROP COLUMN IF EXISTS contact_id',
            'ALTER TABLE public.contracts DROP CONSTRAINT IF EXISTS contracts_foreign_counterparty_id',
            <<<'SQL'
                ALTER TABLE public.contracts
                    ADD CONSTRAINT contracts_foreign_counterparty_id FOREIGN KEY (counterparty_id) REFERENCES public.counterparties(id) ON UPDATE CASCADE ON DELETE CASCADE
            SQL,
            'ALTER TABLE public.contracts ALTER COLUMN counterparty_id SET NOT NULL',
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }
}
