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

namespace App\Module\Deal\Migration;

use Cycle\Migrations\Migration;

/**
 * Полный набор связей сделки с контактами. `deals.contact_id` остаётся
 * основным контактом, а здесь хранятся все связи (amoCRM допускает несколько
 * контактов у одной сделки).
 *
 * @psalm-suppress UnusedClass
 */
final class OrmDefaultCreateDealContactsMigration extends Migration
{
    /** @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null). */
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->database()->execute(<<<'SQL'
            CREATE TABLE public.deal_contacts (
                deal_id bigint NOT NULL,
                contact_id bigint NOT NULL,
                is_main boolean DEFAULT false NOT NULL,
                created_at timestamp(0) without time zone NOT NULL,
                updated_at timestamp(0) without time zone
            )
        SQL);
        $this->database()->execute(<<<'SQL'
            ALTER TABLE ONLY public.deal_contacts
                ADD CONSTRAINT deal_contacts_pkey PRIMARY KEY (deal_id, contact_id)
        SQL);
        $this->database()->execute(<<<'SQL'
            ALTER TABLE ONLY public.deal_contacts
                ADD CONSTRAINT deal_contacts_fk_deal FOREIGN KEY (deal_id) REFERENCES public.deals(id) ON UPDATE CASCADE ON DELETE CASCADE
        SQL);
        $this->database()->execute(<<<'SQL'
            ALTER TABLE ONLY public.deal_contacts
                ADD CONSTRAINT deal_contacts_fk_contact FOREIGN KEY (contact_id) REFERENCES public.contacts(id) ON UPDATE CASCADE ON DELETE CASCADE
        SQL);
        $this->database()->execute(<<<'SQL'
            CREATE INDEX deal_contacts_index_contact_deal ON public.deal_contacts USING btree (contact_id, deal_id)
        SQL);
        $this->database()->execute(<<<'SQL'
            CREATE UNIQUE INDEX deal_contacts_unique_main ON public.deal_contacts USING btree (deal_id) WHERE is_main
        SQL);
        // Сохраняем уже заполненный legacy-контакт сделки как основной.
        $this->database()->execute(<<<'SQL'
            INSERT INTO public.deal_contacts (deal_id, contact_id, is_main, created_at, updated_at)
            SELECT d.id, d.contact_id, true, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
            FROM public.deals d
            WHERE d.contact_id IS NOT NULL AND d.contact_id > 0
            ON CONFLICT (deal_id, contact_id) DO NOTHING
        SQL);
    }

    public function down(): void
    {
        $this->database()->execute(<<<'SQL'
            DROP TABLE IF EXISTS public.deal_contacts CASCADE
        SQL);
    }
}
