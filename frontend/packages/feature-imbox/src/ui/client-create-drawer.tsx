'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useEffect, useId, useMemo, useRef, useState } from 'react';
import type { FormEvent } from 'react';
import { Button, Icon, Select, Text, TextArea, TextInput } from '@gravity-ui/uikit';
import { Xmark } from '@gravity-ui/icons';
import { AppDrawer as Drawer } from '@/finik/shared/ui/app-dialog';
import { errorToMessage } from '@/finik/shared/lib/form';
import { notifyError, notifySuccess } from '@/finik/shared/lib/toasts';
import { useCreateContactMutation } from '@/finik/features/contacts/api/contacts-api';
import { useCounterpartiesQuery } from '@/finik/features/counterparties/api/counterparties-api';
import type { Contact } from '@/finik/entities/contact';
import styles from './client-create-drawer.module.css';

export interface ClientCreateFormValues {
  fullName?: string | null;
  phone?: string | null;
  email?: string | null;
  position?: string | null;
  counterpartyId?: number | null;
  notes?: string | null;
}

export interface ClientCreateDrawerProps {
  open: boolean;
  onClose: () => void;
  /** Вызывается после создания контакта; здесь диалог привязывается к новому клиенту. */
  onCreated: (contact: Contact) => Promise<void> | void;
  /** Известные данные из диалога (участники, чат), которыми заполняется форма. */
  initialValues?: ClientCreateFormValues;
}

/** Offcanvas создания клиента из карточки свойств диалога Imbox. */
export function ClientCreateDrawer({
  open,
  onClose,
  onCreated,
  initialValues,
}: ClientCreateDrawerProps) {
  const titleId = useId();
  const createMutation = useCreateContactMutation();
  const counterpartiesQuery = useCounterpartiesQuery({ page: 1, perPage: 100 });
  const [fullName, setFullName] = useState(initialValues?.fullName ?? '');
  const [phone, setPhone] = useState(initialValues?.phone ?? '');
  const [email, setEmail] = useState(initialValues?.email ?? '');
  const [position, setPosition] = useState(initialValues?.position ?? '');
  const [counterpartyId, setCounterpartyId] = useState(
    initialValues?.counterpartyId == null ? 'none' : String(initialValues.counterpartyId),
  );
  const [notes, setNotes] = useState(initialValues?.notes ?? '');
  const [nameError, setNameError] = useState<string | null>(null);
  const touched = useRef(new Set<string>());
  const wasOpen = useRef(false);
  const pending = createMutation.isPending;

  useEffect(() => {
    if (!open) {
      wasOpen.current = false;
      return;
    }
    if (!wasOpen.current) {
      wasOpen.current = true;
      touched.current.clear();
      setFullName(initialValues?.fullName ?? '');
      setPhone(initialValues?.phone ?? '');
      setEmail(initialValues?.email ?? '');
      setPosition(initialValues?.position ?? '');
      setCounterpartyId(
        initialValues?.counterpartyId == null ? 'none' : String(initialValues.counterpartyId),
      );
      setNotes(initialValues?.notes ?? '');
      setNameError(null);
      return;
    }
    if (initialValues?.fullName && !touched.current.has('fullName')) {
      setFullName(initialValues.fullName);
    }
    if (initialValues?.phone && !touched.current.has('phone')) {
      setPhone(initialValues.phone);
    }
    if (initialValues?.email && !touched.current.has('email')) {
      setEmail(initialValues.email);
    }
    if (initialValues?.position && !touched.current.has('position')) {
      setPosition(initialValues.position);
    }
    if (initialValues?.counterpartyId != null && !touched.current.has('counterpartyId')) {
      setCounterpartyId(String(initialValues.counterpartyId));
    }
    if (initialValues?.notes && !touched.current.has('notes')) {
      setNotes(initialValues.notes);
    }
  }, [
    open,
    initialValues?.fullName,
    initialValues?.phone,
    initialValues?.email,
    initialValues?.position,
    initialValues?.counterpartyId,
    initialValues?.notes,
  ]);

  const counterpartyOptions = useMemo(
    () => [
      { value: 'none', content: 'Самостоятельный клиент' },
      ...(counterpartiesQuery.data?.items ?? []).map((item) => ({
        value: String(item.id),
        content: item.name,
      })),
    ],
    [counterpartiesQuery.data],
  );

  const requestClose = (): void => {
    if (!pending) onClose();
  };

  const submit = async (event: FormEvent<HTMLFormElement>): Promise<void> => {
    event.preventDefault();
    const trimmedName = fullName.trim();
    if (trimmedName === '') {
      setNameError('Укажите ФИО клиента');
      return;
    }
    setNameError(null);
    try {
      const contact = await createMutation.mutateAsync({
        fullName: trimmedName,
        position: position.trim() === '' ? null : position.trim(),
        phone: phone.trim() === '' ? null : phone.trim(),
        email: email.trim() === '' ? null : email.trim(),
        counterpartyId: counterpartyId === 'none' ? null : Number(counterpartyId),
        notes: notes.trim() === '' ? null : notes.trim(),
        tags: [],
        isAvailableForAll: true,
      });
      await onCreated(contact);
      notifySuccess('Клиент создан');
      onClose();
    } catch (error) {
      notifyError('Не удалось создать клиента или привязать его к диалогу', errorToMessage(error));
    }
  };

  return (
    <Drawer
      open={open}
      onOpenChange={(nextOpen) => {
        if (!nextOpen) requestClose();
      }}
      placement="right"
      size={520}
      contentOverflow="visible"
      contentClassName={styles.drawerPanel}
      className={styles.drawerRoot}
      aria-labelledby={titleId}
      qa="imbox-client-drawer"
    >
      <div className={styles.drawerPanelInner}>
        <header className={styles.drawerHeader}>
          <div className={styles.titleWrap}>
            <Text id={titleId} as="h2" variant="subheader-2">
              Новый клиент
            </Text>
            <Text color="complementary" variant="caption-1">
              Клиент будет создан в CRM и привязан к текущему диалогу.
            </Text>
          </div>
          <Button
            view="flat"
            size="m"
            onClick={requestClose}
            disabled={pending}
            aria-label="Закрыть форму создания клиента"
            qa="imbox-client-close"
          >
            <Icon data={Xmark} size={18} aria-hidden="true" />
          </Button>
        </header>

        <form className={styles.drawerForm} onSubmit={(event) => void submit(event)} noValidate>
          <div className={styles.drawerBody}>
            <div className={styles.fieldGrid}>
              <TextInput
                label="ФИО"
                placeholder="Иванов Иван Иванович"
                value={fullName}
                onUpdate={(value) => {
                  touched.current.add('fullName');
                  setFullName(value);
                  if (nameError) setNameError(null);
                }}
                validationState={nameError ? 'invalid' : undefined}
                errorMessage={nameError ?? undefined}
                qa="imbox-client-full-name"
              />
              <TextInput
                label="Телефон"
                placeholder="+7 (999) 123-45-67"
                value={phone}
                onUpdate={(value) => {
                  touched.current.add('phone');
                  setPhone(value);
                }}
                qa="imbox-client-phone"
              />
            </div>
            <TextInput
              label="Email"
              type="email"
              placeholder="mail@example.com"
              value={email}
              onUpdate={(value) => {
                touched.current.add('email');
                setEmail(value);
              }}
              qa="imbox-client-email"
            />
            <TextInput
              label="Должность"
              placeholder="Директор"
              value={position}
              onUpdate={(value) => {
                touched.current.add('position');
                setPosition(value);
              }}
              qa="imbox-client-position"
            />
            <Select
              label="Контрагент"
              width="max"
              value={[counterpartyId]}
              options={counterpartyOptions}
              onUpdate={(value) => {
                touched.current.add('counterpartyId');
                setCounterpartyId(value[0] ?? 'none');
              }}
              placeholder="Выберите контрагента"
              qa="imbox-client-counterparty"
            />
            <TextArea
              placeholder="Заметки о клиенте"
              aria-label="Заметки о клиенте"
              minRows={3}
              value={notes}
              onUpdate={(value) => {
                touched.current.add('notes');
                setNotes(value);
              }}
              qa="imbox-client-notes"
            />
          </div>

          <footer className={styles.drawerFooter}>
            <Button
              view="outlined"
              size="m"
              onClick={requestClose}
              disabled={pending}
              qa="imbox-client-cancel"
            >
              Отмена
            </Button>
            <Button
              view="action"
              size="m"
              type="submit"
              loading={pending}
              qa="imbox-client-submit"
            >
              Создать
            </Button>
          </footer>
        </form>
      </div>
    </Drawer>
  );
}
