<?php

declare(strict_types=1);

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace App\Module\Transaction\Migration;

use Cycle\Migrations\Migration;

/**
 * Связывает банковские операции с карточкой контакта (физического лица).
 * Контрагенты продолжают храниться в counterparty_id.
 */
class OrmDefaultAddTransactionContact extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $statements = [
            'ALTER TABLE public.transactions ADD COLUMN contact_id bigint',
            <<<'SQL'
                ALTER TABLE ONLY public.transactions
                    ADD CONSTRAINT transactions_foreign_contact_id FOREIGN KEY (contact_id) REFERENCES public.contacts(id) ON UPDATE SET NULL ON DELETE SET NULL
            SQL,
            'CREATE INDEX transactions_index_contact_id ON public.transactions USING btree (contact_id)',
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }
    }

    public function down(): void
    {
        $this->database()->execute('DROP INDEX IF EXISTS public.transactions_index_contact_id');
        $this->database()->execute('ALTER TABLE public.transactions DROP CONSTRAINT IF EXISTS transactions_foreign_contact_id');
        $this->database()->execute('ALTER TABLE public.transactions DROP COLUMN IF EXISTS contact_id');
    }
}
