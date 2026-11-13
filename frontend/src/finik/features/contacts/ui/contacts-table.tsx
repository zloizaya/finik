/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { Button, DropdownMenu, Label, Table, Text } from '@gravity-ui/uikit';
import type { DropdownMenuItem, TableColumnConfig } from '@gravity-ui/uikit';
import { Archive, ArrowRight, EllipsisVertical, Pencil, TrashBin } from '@gravity-ui/icons';
import type { Contact } from '../../../entities/contact';
import { formatPhone } from '../../../entities/contact';
import { isInteractiveRowClick } from '../../../shared/lib/table';
import { ContactPerson, ContactStatusLabel, MutedDash } from './contact-display';
import type { ContactColumnKey } from './use-visible-columns';
import styles from './contacts.module.css';

interface RowActionsProps {
  contact: Contact;
  onEdit: (contact: Contact) => void;
  onDelete: (contact: Contact) => void;
  onArchive: (contact: Contact) => void;
  onActivate: (contact: Contact) => void;
  onOpen: (contact: Contact) => void;
}

function RowActions({ contact, onEdit, onDelete, onArchive, onActivate, onOpen }: RowActionsProps) {
  const items: DropdownMenuItem[] = [
    {
      text: 'Открыть карточку',
      iconStart: <ArrowRight width={16} height={16} aria-hidden />,
      action: () => onOpen(contact),
    },
    {
      text: 'Редактировать',
      iconStart: <Pencil width={16} height={16} aria-hidden />,
      action: () => onEdit(contact),
    },
  ];

  items.push(
    contact.status === 'archived'
      ? {
          text: 'Вернуть из архива',
          iconStart: <Archive width={16} height={16} aria-hidden />,
          action: () => onActivate(contact),
        }
      : {
          text: 'В архив',
          iconStart: <Archive width={16} height={16} aria-hidden />,
          action: () => onArchive(contact),
        },
  );

  items.push({
    text: 'Удалить',
    theme: 'danger',
    iconStart: <TrashBin width={16} height={16} aria-hidden />,
    action: () => onDelete(contact),
  });

  return (
    <span className={styles.actions} onClick={(event) => event.stopPropagation()}>
      <DropdownMenu
        aria-label={`Действия с контактом ${contact.fullName}`}
        items={items}
        switcher={
          <Button view="flat" size="s" qa={`contact-actions-${contact.id}`}>
            <Button.Icon>
              <EllipsisVertical width={16} height={16} aria-hidden />
            </Button.Icon>
          </Button>
        }
      />
    </span>
  );
}

interface ContactsTableProps {
  contacts: Contact[];
  visibleColumns: ContactColumnKey[];
  onOpen: (contact: Contact) => void;
  onEdit: (contact: Contact) => void;
  onDelete: (contact: Contact) => void;
  onArchive: (contact: Contact) => void;
  onActivate: (contact: Contact) => void;
}

export function ContactsTable({
  contacts,
  visibleColumns,
  onOpen,
  onEdit,
  onDelete,
  onArchive,
  onActivate,
}: ContactsTableProps) {
  const isVisible = (key: ContactColumnKey) => key === 'fullName' || visibleColumns.includes(key);

  const columns: TableColumnConfig<Contact>[] = [
    {
      id: 'fullName',
      name: 'ФИО',
      template: (contact) => <ContactPerson fullName={contact.fullName} position={contact.position} />,
    },
  ];

  if (isVisible('counterparty')) {
    columns.push({
      id: 'counterparty',
      name: 'Контрагент',
      template: (contact) =>
        contact.counterpartyName ? (
          <Text>{contact.counterpartyName}</Text>
        ) : (
          <Text color="secondary">Самостоятельный клиент</Text>
        ),
    });
  }

  if (isVisible('phone')) {
    columns.push({
      id: 'phone',
      name: 'Телефон',
      template: (contact) => {
        const phone = formatPhone(contact.phone);
        return phone ? <span className={styles.mono}>{phone}</span> : <MutedDash />;
      },
    });
  }

  if (isVisible('email')) {
    columns.push({
      id: 'email',
      name: 'Email',
      template: (contact) =>
        contact.email ? <span className={styles.nowrap}>{contact.email}</span> : <MutedDash />,
    });
  }

  if (isVisible('responsible')) {
    columns.push({
      id: 'responsible',
      name: 'Ответственный',
      template: (contact) =>
        contact.isAvailableForAll ? (
          <Label size="xs" theme="info">
            Доступен для всех
          </Label>
        ) : contact.responsibleName ? (
          <Text>{contact.responsibleName}</Text>
        ) : (
          <Text color="secondary">Не назначен</Text>
        ),
    });
  }

  if (isVisible('status')) {
    columns.push({
      id: 'status',
      name: 'Статус',
      template: (contact) => (
        <ContactStatusLabel status={contact.status} qa={`contact-status-${contact.id}`} />
      ),
    });
  }

  columns.push({
    id: 'actions',
    name: '',
    align: 'end',
    sticky: 'end',
    template: (contact) => (
      <RowActions
        contact={contact}
        onOpen={onOpen}
        onEdit={onEdit}
        onDelete={onDelete}
        onArchive={onArchive}
        onActivate={onActivate}
      />
    ),
  });

  return (
    <div className={styles.tableScroll}>
      <Table
        columns={columns}
        data={contacts}
        className={styles.table}
        width="max"
        qa="contacts-table"
        getRowId={(contact) => String(contact.id)}
        onRowClick={(contact, _index, event) => {
          if (!isInteractiveRowClick(event)) onOpen(contact);
        }}
      />
    </div>
  );
}
