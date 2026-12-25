/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

'use client';

import { useEffect, useMemo, useRef, useState } from 'react';
import { Checkbox, Select, TextArea, TextInput, Tooltip } from '@gravity-ui/uikit';
import { Dialog } from '@/finik/shared/ui/app-dialog';
import type { Contact } from '../../../entities/contact';
import type { User } from '../../../entities/user';
import { ApiError } from '../../../shared/api/http-client';
import { useUsersQuery } from '../../auth/api/auth-api';
import { useAuthStore } from '../../auth/model/auth-store';
import { useCounterpartiesQuery } from '../../counterparties/api/counterparties-api';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { useModuleEnabled } from '../../modules/ui/module-gate';
import { useCustomFieldsQuery } from '../../custom-fields/api/custom-fields-api';
import {
  buildCustomFieldPayload,
  customFieldServerErrors,
  initialCustomFieldFormValues,
} from '../../custom-fields/lib/custom-fields';
import { useCustomReferenceData } from '../../custom-fields/lib/use-custom-reference-data';
import { CustomFieldsSection } from '../../custom-fields/ui/custom-fields-section';
import { isCustomFieldVisible } from '../../../entities/custom-field';
import { useCreateContactMutation, useUpdateContactMutation } from '../api/contacts-api';
import styles from './contacts.module.css';

function userDisplayName(user: User): string {
  const name = [user.lastName, user.firstName, user.middleName]
    .filter((part): part is string => Boolean(part && part.trim() !== ''))
    .join(' ')
    .trim();
  return name !== '' ? name : user.email;
}

interface ContactFormModalProps {
  open: boolean;
  contact?: Contact | null;
  /** Предзаполнить контрагента (вкладка контактов на карточке контрагента). */
  defaultCounterpartyId?: number | null;
  onClose: () => void;
}

/** Создание и редактирование контакта. */
export function ContactFormModal({
  open,
  contact = null,
  defaultCounterpartyId = null,
  onClose,
}: ContactFormModalProps) {
  if (!open) return null;
  return (
    <ContactFormContent
      contact={contact}
      defaultCounterpartyId={defaultCounterpartyId}
      onClose={onClose}
    />
  );
}

function ContactFormContent({
  contact,
  defaultCounterpartyId,
  onClose,
}: {
  contact: Contact | null;
  defaultCounterpartyId: number | null;
  onClose: () => void;
}) {
  const create = useCreateContactMutation();
  const update = useUpdateContactMutation(contact?.id ?? 0);
  const counterparties = useCounterpartiesQuery({ page: 1, perPage: 100 });
  const canReadUsers = useAuthStore((state) => state.grants.users === true);
  const users = useUsersQuery(canReadUsers);

  const [fullName, setFullName] = useState(contact?.fullName ?? '');
  const [position, setPosition] = useState(contact?.position ?? '');
  const [phone, setPhone] = useState(contact?.phone ?? '');
  const [email, setEmail] = useState(contact?.email ?? '');
  const initialCounterparty = contact?.counterpartyId ?? defaultCounterpartyId;
  const [counterpartyId, setCounterpartyId] = useState(
    initialCounterparty == null ? 'none' : String(initialCounterparty),
  );
  const [tags, setTags] = useState((contact?.tags ?? []).join(', '));
  const [notes, setNotes] = useState(contact?.notes ?? '');
  const [nameError, setNameError] = useState<string | null>(null);
  /**
   * Ответственного по умолчанию подставляет бэкенд (текущий пользователь),
   * поэтому на фронте автоподстановку не дублируем.
   */
  const [responsibleOverride, setResponsibleOverride] = useState<number | null | undefined>(undefined);
  const responsibleId =
    responsibleOverride === undefined ? (contact?.responsibleId ?? null) : responsibleOverride;
  const [availableForAll, setAvailableForAll] = useState(contact?.isAvailableForAll ?? true);
  const responsibleLocked = !canReadUsers || users.isError;
  const responsibleDisabled = responsibleLocked || availableForAll;
  const responsibleTooltip = responsibleLocked
    ? 'Доступно только администратору.'
    : availableForAll
      ? 'Не требуется, если доступен для всех'
      : undefined;

  const contactEnabled = useModuleEnabled('contact');
  const customFieldsQuery = useCustomFieldsQuery('contact', { enabled: contactEnabled });
  const customFieldDefinitions = useMemo(
    () =>
      (customFieldsQuery.data ?? []).filter((field) => isCustomFieldVisible(field, 'form')),
    [customFieldsQuery.data],
  );
  const [customFieldValues, setCustomFieldValues] = useState<Record<string, unknown>>({});
  const [customFieldErrors, setCustomFieldErrors] = useState<Record<string, string>>({});
  const [customFieldsRootError, setCustomFieldsRootError] = useState<string | null>(null);
  const customFieldsInitializedRef = useRef<string | null>(null);
  const customReferenceData = useCustomReferenceData(
    customFieldDefinitions,
    contact?.customFields,
  );

  useEffect(() => {
    if (!contactEnabled || !customFieldsQuery.data) return;
    const key = contact ? `contact:${contact.id}` : 'new';
    if (customFieldsInitializedRef.current === key) return;
    setCustomFieldValues(
      initialCustomFieldFormValues(customFieldDefinitions, contact?.customFields, contact === null),
    );
    customFieldsInitializedRef.current = key;
  }, [contactEnabled, customFieldsQuery.data, customFieldDefinitions, contact]);

  const showCustomFields =
    contactEnabled &&
    (customFieldsQuery.isLoading ||
      customFieldsQuery.isError ||
      customFieldDefinitions.length > 0);

  const counterpartyOptions = useMemo(
    () => [
      { value: 'none', content: 'Самостоятельный клиент' },
      ...(counterparties.data?.items ?? []).map((item) => ({ value: String(item.id), content: item.name })),
    ],
    [counterparties.data],
  );

  const responsibleOptions = useMemo(
    () => [
      { value: 'none', content: 'Не назначен' },
      ...(users.data ?? []).map((user) => ({ value: user.userId, content: userDisplayName(user) })),
    ],
    [users.data],
  );

  const pending = create.isPending || update.isPending;
  const isEdit = contact !== null;

  const submit = async () => {
    if (fullName.trim() === '') {
      setNameError('Укажите ФИО контакта');
      return;
    }

    setNameError(null);

    const customResult = buildCustomFieldPayload(
      customFieldDefinitions,
      customFieldValues,
      isEdit ? contact?.customFields : null,
      isEdit ? 'edit' : 'create',
    );
    if (Object.keys(customResult.errors).length > 0) {
      setCustomFieldErrors(customResult.errors);
      setCustomFieldsRootError(null);
      return;
    }
    setCustomFieldErrors({});
    setCustomFieldsRootError(null);

    const payload = {
      fullName: fullName.trim(),
      position: position.trim() === '' ? null : position.trim(),
      phone: phone.trim() === '' ? null : phone.trim(),
      email: email.trim() === '' ? null : email.trim(),
      counterpartyId: counterpartyId === 'none' ? null : Number(counterpartyId),
      tags: tags
        .split(',')
        .map((tag) => tag.trim())
        .filter((tag) => tag !== ''),
      notes: notes.trim() === '' ? null : notes.trim(),
      responsibleId: availableForAll ? null : responsibleId,
      isAvailableForAll: availableForAll,
      ...(Object.keys(customResult.payload).length > 0
        ? { customFields: customResult.payload }
        : {}),
    };

    try {
      if (isEdit) {
        await update.mutateAsync(payload);
        notifySuccess('Контакт сохранён');
      } else {
        await create.mutateAsync(payload);
        notifySuccess('Контакт создан');
      }

      onClose();
    } catch (error) {
      if (error instanceof ApiError && error.isValidationError) {
        const customErrors = customFieldServerErrors(error.errorData);
        if (Object.keys(customErrors.fields).length > 0 || customErrors.root) {
          setCustomFieldErrors(customErrors.fields);
          setCustomFieldsRootError(customErrors.root);
          return;
        }
      }
      notifyError('Не удалось сохранить контакт', error instanceof Error ? error.message : undefined);
    }
  };

  return (
    <Dialog
      open
      onClose={onClose}
      maxWidth="m"
      className={styles.dialog}
      aria-label={isEdit ? 'Редактировать контакт' : 'Новый контакт'}
      qa="contact-form-dialog"
    >
      <Dialog.Header caption={isEdit ? 'Редактировать контакт' : 'Новый контакт'} />
      <Dialog.Body>
        <div className={styles.form}>
          <TextInput
            label="ФИО"
            placeholder="Иванов Иван Иванович"
            value={fullName}
            onUpdate={(value) => {
              setFullName(value);
              if (nameError) setNameError(null);
            }}
            validationState={nameError ? 'invalid' : undefined}
            errorMessage={nameError ?? undefined}
            className={styles.control}
            qa="contact-full-name"
          />
          <div className={styles.formGrid}>
            <TextInput
              label="Должность"
              placeholder="Директор"
              value={position}
              onUpdate={setPosition}
              className={styles.control}
              qa="contact-position"
            />
            <TextInput
              label="Телефон"
              placeholder="+7 (999) 123-45-67"
              value={phone}
              onUpdate={setPhone}
              className={styles.control}
              qa="contact-phone"
            />
          </div>
          <TextInput
            label="Email"
            type="email"
            placeholder="mail@example.com"
            value={email}
            onUpdate={setEmail}
            className={styles.control}
            qa="contact-email"
          />
          <Select
            label="Контрагент"
            width="max"
            value={[counterpartyId]}
            options={counterpartyOptions}
            onUpdate={(value) => setCounterpartyId(value[0] ?? 'none')}
            qa="contact-counterparty"
            className={styles.control}
          />
          <Tooltip content={responsibleTooltip} disablePortal>
            <div className={styles.control}>
              <Select
                label="Ответственный пользователь"
                size="m"
                width="max"
                value={[responsibleLocked || responsibleId === null ? 'none' : String(responsibleId)]}
                options={responsibleOptions}
                onUpdate={(value) => {
                  const next = value[0] ?? 'none';
                  setResponsibleOverride(next === 'none' ? null : Number(next));
                }}
                placeholder="Выберите ответственного"
                disabled={responsibleDisabled}
                qa="contact-responsible"
                className={styles.control}
              />
            </div>
          </Tooltip>
          <Tooltip content={responsibleLocked ? 'Доступно только администратору.' : undefined} disablePortal>
            <div className={styles.checkboxField}>
              <Checkbox
                checked={availableForAll}
                onUpdate={setAvailableForAll}
                disabled={responsibleLocked}
                content="Доступен для всех пользователей"
                qa="contact-available-all"
              />
            </div>
          </Tooltip>

          <TextInput
            label="Теги"
            placeholder="VIP, Клиент (через запятую)"
            value={tags}
            onUpdate={setTags}
            className={styles.control}
            qa="contact-tags"
          />
          <TextArea
            placeholder="Заметки о контакте"
            minRows={3}
            value={notes}
            onUpdate={setNotes}
            className={styles.control}
            qa="contact-notes"
          />
          {showCustomFields ? (
            <CustomFieldsSection
              entityType="contact"
              fields={customFieldDefinitions}
              values={customFieldValues}
              errors={customFieldErrors}
              rootError={customFieldsRootError}
              onChange={(code, value) => {
                setCustomFieldValues((previous) => ({ ...previous, [code]: value }));
                setCustomFieldErrors((previous) => {
                  if (!(code in previous)) return previous;
                  const next = { ...previous };
                  delete next[code];
                  return next;
                });
                setCustomFieldsRootError(null);
              }}
              referenceData={customReferenceData}
              currency="RUB"
              loading={customFieldsQuery.isLoading}
              loadError={
                customFieldsQuery.isError ? customFieldsQuery.error.message : null
              }
              onRetry={() => void customFieldsQuery.refetch()}
            />
          ) : null}
        </div>
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonCancel={onClose}
        onClickButtonApply={() => void submit()}
        propsButtonApply={{ loading: pending, qa: 'contact-submit' }}
        textButtonApply={isEdit ? 'Сохранить' : 'Создать'}
        textButtonCancel="Отмена"
      />
    </Dialog>
  );
}
