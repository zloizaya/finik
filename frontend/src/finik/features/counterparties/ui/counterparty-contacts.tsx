/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

'use client';

import { useState } from 'react';
import { Button, Flex, Table, Text } from '@gravity-ui/uikit';
import type { TableColumnConfig } from '@gravity-ui/uikit';
import { Person, Plus } from '@gravity-ui/icons';
import type { Contact } from '../../../entities/contact';
import { formatPhone } from '../../../entities/contact';
import { ErrorState, SectionLoader } from '../../../shared/ui';
import { navigateToContact } from '../../../app/router';
import { useCounterpartyContactsQuery } from '../../contacts/api/contacts-api';
import { ContactFormModal, ContactPerson, ContactStatusLabel, MutedDash } from '../../contacts/ui';
import styles from './counterparty-sections.module.css';

/** Контакты контрагента (реальные данные модуля «Контакты»). */
export function CounterpartyContacts({ counterpartyId }: { counterpartyId: number }) {
  const query = useCounterpartyContactsQuery(counterpartyId);
  const [createOpen, setCreateOpen] = useState(false);

  const columns: TableColumnConfig<Contact>[] = [
    {
      id: 'fullName',
      name: 'ФИО',
      template: (contact) => <ContactPerson fullName={contact.fullName} position={contact.position} />,
    },
    {
      id: 'phone',
      name: 'Телефон',
      template: (contact) => {
        const phone = formatPhone(contact.phone);
        return phone ? <span className={styles.amount}>{phone}</span> : <MutedDash />;
      },
    },
    {
      id: 'email',
      name: 'Email',
      template: (contact) => (contact.email ? <Text>{contact.email}</Text> : <MutedDash />),
    },
    {
      id: 'status',
      name: 'Статус',
      template: (contact) => <ContactStatusLabel status={contact.status} />,
    },
  ];

  if (query.isLoading) return <SectionLoader />;
  if (query.isError) return <ErrorState message={query.error.message} onRetry={() => void query.refetch()} />;

  const contacts = query.data?.items ?? [];

  return (
    <div className={styles.stack} data-qa="counterparty-contacts-panel">
      {contacts.length === 0 ? (
        <div className={styles.contactsEmpty} data-qa="counterparty-contacts-empty">
          <Person
            width={64}
            height={64}
            aria-hidden
            className={styles.contactsEmptyIcon}
            data-qa="counterparty-contacts-empty-icon"
          />
          <div className={styles.contactsEmptyTitle}>Контактов нет</div>
          <div className={styles.contactsEmptyText}>
            Добавьте контактное лицо и привяжите его к этому контрагенту
          </div>
          <div className={styles.contactsEmptyAction}>
            <Button view="action" size="m" onClick={() => setCreateOpen(true)} qa="counterparty-contact-create">
              <Button.Icon>
                <Plus width={16} height={16} aria-hidden />
              </Button.Icon>
              Добавить контакт
            </Button>
          </div>
        </div>
      ) : (
        <>
          <Flex
            justifyContent="flex-end"
            alignItems="center"
            wrap="wrap"
            className={styles.contactsToolbar}
          >
            <Button
              view="action"
              size="m"
              onClick={() => setCreateOpen(true)}
              qa="counterparty-contact-create-top"
            >
              <Button.Icon>
                <Plus width={16} height={16} aria-hidden />
              </Button.Icon>
              Добавить контакт
            </Button>
          </Flex>

          <div className={styles.tableScroll}>
            <Table
              columns={columns}
              data={contacts}
              width="max"
              qa="counterparty-contacts-table"
              getRowId={(contact) => String(contact.id)}
              onRowClick={(contact) => navigateToContact(contact.id)}
            />
          </div>
        </>
      )}

      <ContactFormModal
        open={createOpen}
        defaultCounterpartyId={counterpartyId}
        onClose={() => setCreateOpen(false)}
      />
    </div>
  );
}
