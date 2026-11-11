/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useState } from 'react';
import {
  Button,
  Dialog,
  Flex,
  Icon,
  Table,
  Text,
  TextInput,
} from '@gravity-ui/uikit';
import type { TableColumnConfig } from '@gravity-ui/uikit';
import { Envelope, Pencil, Person, Handset, Plus, TrashBin } from '@gravity-ui/icons';
import { notifySuccess } from '../../../shared/lib/toasts';
import { useLocalStorageState } from './use-local-storage';
import styles from './counterparty-contacts.module.css';

export interface CounterpartyContact {
  id: number;
  name: string;
  position: string;
  phone: string;
  email: string;
}

function isContact(value: unknown): value is CounterpartyContact {
  if (!value || typeof value !== 'object') return false;
  const contact = value as Partial<CounterpartyContact>;
  return (
    typeof contact.id === 'number' &&
    typeof contact.name === 'string' &&
    typeof contact.position === 'string' &&
    typeof contact.phone === 'string' &&
    typeof contact.email === 'string'
  );
}

const EMAIL_RE = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

/** Контакты контрагента. API их не поддерживает, поэтому данные локальные. */
export function CounterpartyContacts({ counterpartyId }: { counterpartyId: number }) {
  const [stored, setStored] = useLocalStorageState<unknown>(
    `finik.counterparty.contacts.${counterpartyId}`,
    [],
  );
  const contacts: CounterpartyContact[] = Array.isArray(stored)
    ? stored.filter(isContact)
    : [];

  const [dialogOpen, setDialogOpen] = useState(false);
  const [editing, setEditing] = useState<CounterpartyContact | null>(null);
  const [name, setName] = useState('');
  const [position, setPosition] = useState('');
  const [phone, setPhone] = useState('');
  const [email, setEmail] = useState('');

  const emailValid = email.trim() === '' || EMAIL_RE.test(email.trim());
  const canSave = name.trim() !== '' && emailValid;

  const resetForm = () => {
    setName('');
    setPosition('');
    setPhone('');
    setEmail('');
    setEditing(null);
  };

  const openCreate = () => {
    resetForm();
    setDialogOpen(true);
  };

  const openEdit = (contact: CounterpartyContact) => {
    setEditing(contact);
    setName(contact.name);
    setPosition(contact.position);
    setPhone(contact.phone);
    setEmail(contact.email);
    setDialogOpen(true);
  };

  const closeDialog = () => {
    setDialogOpen(false);
    resetForm();
  };

  const save = () => {
    if (!canSave) return;
    const next: CounterpartyContact = {
      id: editing?.id ?? Date.now(),
      name: name.trim(),
      position: position.trim(),
      phone: phone.trim(),
      email: email.trim(),
    };
    setStored(
      editing
        ? contacts.map((contact) => (contact.id === editing.id ? next : contact))
        : [...contacts, next],
    );
    notifySuccess(editing ? 'Контакт обновлён' : 'Контакт добавлен');
    closeDialog();
  };

  const remove = (contact: CounterpartyContact) => {
    setStored(contacts.filter((item) => item.id !== contact.id));
    notifySuccess('Контакт удалён');
  };

  const columns: TableColumnConfig<CounterpartyContact>[] = [
    {
      id: 'name',
      name: 'ФИО',
      template: (contact) => (
        <span className={styles.name}>
          <span className={styles.avatar}>
            <Icon data={Person} size={14} />
          </span>
          {contact.name}
        </span>
      ),
    },
    {
      id: 'position',
      name: 'Должность',
      template: (contact) => contact.position || <Text color="secondary">—</Text>,
    },
    {
      id: 'phone',
      name: 'Телефон',
      template: (contact) =>
        contact.phone ? (
          <span className={styles.contactRow}>
            <Icon data={Handset} size={14} />
            {contact.phone}
          </span>
        ) : (
          <Text color="secondary">—</Text>
        ),
    },
    {
      id: 'email',
      name: 'Email',
      template: (contact) =>
        contact.email ? (
          <span className={styles.contactRow}>
            <Icon data={Envelope} size={14} />
            {contact.email}
          </span>
        ) : (
          <Text color="secondary">—</Text>
        ),
    },
    {
      id: 'actions',
      name: '',
      align: 'end',
      width: 100,
      template: (contact) => (
        <Flex gap="1" justifyContent="flex-end">
          <Button
            view="flat"
            size="s"
            aria-label={`Редактировать контакт «${contact.name}»`}
            onClick={() => openEdit(contact)}
            qa={`counterparty-contact-edit-${contact.id}`}
          >
            <Pencil width={14} height={14} />
          </Button>
          <Button
            view="flat-danger"
            size="s"
            aria-label={`Удалить контакт «${contact.name}»`}
            onClick={() => remove(contact)}
            qa={`counterparty-contact-delete-${contact.id}`}
          >
            <TrashBin width={14} height={14} />
          </Button>
        </Flex>
      ),
    },
  ];

  return (
    <div className={styles.wrapper} data-qa="counterparty-contacts">
      <Flex alignItems="center" justifyContent="space-between" gap="2">
        <Flex alignItems="center" gap="2">
          <Text variant="subheader-2">Контакты</Text>
          {contacts.length > 0 ? (
            <Text variant="body-1" color="secondary">
              {contacts.length}
            </Text>
          ) : null}
        </Flex>
        <Button view="action" size="m" onClick={openCreate} qa="counterparty-contact-add">
          <Plus width={16} height={16} />
          Добавить контакт
        </Button>
      </Flex>

      {contacts.length === 0 ? (
        <div className={styles.empty}>
          <Icon data={Person} size={32} />
          <Text variant="subheader-2">Контактов нет, добавьте первый</Text>
          <Text variant="body-1" color="secondary">
            Сохраняйте телефоны и email менеджеров, бухгалтеров и руководителей.
          </Text>
          <Button view="outlined" onClick={openCreate}>
            <Plus width={16} height={16} />
            Добавить контакт
          </Button>
        </div>
      ) : (
        <Table
          columns={columns}
          data={contacts}
          getRowId={(contact) => String(contact.id)}
          width="max"
          qa="counterparty-contacts-table"
        />
      )}

      <Dialog
        open={dialogOpen}
        onClose={closeDialog}
        size="m"
        aria-label={editing ? 'Редактировать контакт' : 'Новый контакт'}
        qa="counterparty-contact-dialog"
      >
        <Dialog.Header caption={editing ? 'Редактировать контакт' : 'Новый контакт'} />
        <Dialog.Body>
          <div className={styles.form}>
            <TextInput
              label="ФИО"
              value={name}
              onUpdate={setName}
              placeholder="Фамилия Имя Отчество"
              qa="counterparty-contact-name"
            />
            <TextInput
              label="Должность"
              value={position}
              onUpdate={setPosition}
              placeholder="Генеральный директор"
              qa="counterparty-contact-position"
            />
            <TextInput
              label="Телефон"
              value={phone}
              onUpdate={setPhone}
              placeholder="+7 900 000-00-00"
              qa="counterparty-contact-phone"
            />
            <TextInput
              label="Email"
              type="email"
              value={email}
              onUpdate={setEmail}
              placeholder="name@company.ru"
              validationState={emailValid ? undefined : 'invalid'}
              errorMessage={emailValid ? undefined : 'Некорректный email'}
              qa="counterparty-contact-email"
            />
            {/* TODO(backend): API контактов контрагента отсутствует — данные хранятся в localStorage. */}
            <Text variant="caption-2" color="secondary">
              Контакты сохраняются локально на этом устройстве.
            </Text>
          </div>
        </Dialog.Body>
        <Dialog.Footer
          onClickButtonCancel={closeDialog}
          onClickButtonApply={save}
          textButtonApply="Сохранить"
          textButtonCancel="Отмена"
          propsButtonApply={{ disabled: !canSave }}
        />
      </Dialog>
    </div>
  );
}
