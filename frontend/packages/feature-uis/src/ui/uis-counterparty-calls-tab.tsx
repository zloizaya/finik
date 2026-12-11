'use client';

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

import { Button } from '@gravity-ui/uikit';
import { navigate } from '@/finik/app/router';
import { useCounterpartyContactsQuery } from '@/finik/features/contacts/api/contacts-api';
import { UisCallButton } from './uis-call-button';
import { UisCallLogList } from './uis-call-log-list';

interface UisCounterpartyCallsTabProps {
  counterpartyId: number;
  phone: string | null;
}

/** Вкладка «Звонки» карточки контрагента. */
export function UisCounterpartyCallsTab({ counterpartyId, phone }: UisCounterpartyCallsTabProps) {
  const contactsQuery = useCounterpartyContactsQuery(counterpartyId);
  const contactPhone = contactsQuery.data?.items.find((contact) => contact.phone)?.phone ?? null;
  const target = phone ?? contactPhone;

  return (
    <div>
      <div style={{ display: 'flex', gap: 8, marginBottom: 16, flexWrap: 'wrap' }}>
        <UisCallButton toNumber={target} counterpartyId={counterpartyId} qa="counterparty-uis-call" />
        <Button view="flat" onClick={() => navigate('settings')} qa="counterparty-uis-settings">
          Настроить телефонию
        </Button>
      </div>
      <UisCallLogList counterpartyId={counterpartyId} title="История звонков" table />
    </div>
  );
}
