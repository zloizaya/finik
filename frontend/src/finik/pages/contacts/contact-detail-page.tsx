'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useState } from 'react';
import { ConfirmDialog, ErrorState, SectionLoader } from '../../shared/ui';
import { notifyError, notifySuccess } from '../../shared/lib/toasts';
import { currentContactId, navigate } from '../../app/router';
import {
  useContactQuery,
  useDeleteContactMutation,
  usePatchContactMutation,
} from '../../features/contacts/api/contacts-api';
import { ContactDeals, ContactFeed, ContactFormModal, ContactHeader, ContactSidebar } from '../../features/contacts/ui';
import { ImboxRecentConversations } from '../../features/imbox/ui/imbox-recent-conversations';
import { useModuleEnabled } from '../../features/modules/ui/module-gate';
import styles from '../../features/contacts/ui/contacts.module.css';

export function ContactDetailPage() {
  const id = currentContactId();
  const query = useContactQuery(id);
  const patch = usePatchContactMutation();
  const remove = useDeleteContactMutation();
  const imboxEnabled = useModuleEnabled('imbox');

  const [editOpen, setEditOpen] = useState(false);
  const [archiveOpen, setArchiveOpen] = useState(false);
  const [deleteOpen, setDeleteOpen] = useState(false);

  if (id === null) {
    return <ErrorState message="Некорректный идентификатор контакта" onRetry={() => navigate('contacts')} />;
  }
  if (query.isLoading) return <SectionLoader />;
  if (query.isError || !query.data) {
    return <ErrorState message={query.error?.message ?? 'Контакт не найден'} onRetry={() => void query.refetch()} />;
  }

  const contact = query.data;

  const changeStatus = (next: 'active' | 'archived') => {
    patch.mutate(
      { id: contact.id, payload: { status: next } },
      {
        onSuccess: () => {
          notifySuccess(next === 'archived' ? 'Контакт в архиве' : 'Контакт возвращён из архива');
          setArchiveOpen(false);
        },
        onError: (error) => notifyError('Не удалось изменить статус контакта', error.message),
      },
    );
  };

  const rename = (fullName: string) => {
    patch.mutate(
      { id: contact.id, payload: { fullName } },
      {
        onSuccess: () => notifySuccess('ФИО обновлено'),
        onError: (error) => notifyError('Не удалось обновить ФИО', error.message),
      },
    );
  };

  const removeContact = () => {
    remove.mutate(contact.id, {
      onSuccess: () => {
        notifySuccess('Контакт удалён');
        navigate('contacts');
      },
      onError: (error) => notifyError('Не удалось удалить контакт', error.message),
    });
  };

  return (
    <div className={styles.page}>
      <ContactHeader
        contact={contact}
        archiving={patch.isPending}
        deleting={remove.isPending}
        savingName={patch.isPending}
        onEdit={() => setEditOpen(true)}
        onArchive={() => setArchiveOpen(true)}
        onActivate={() => changeStatus('active')}
        onDelete={() => setDeleteOpen(true)}
        onRename={rename}
      />

      <div className={styles.details}>
        <ContactFeed contactId={contact.id} />
        <div className={styles.sidebarColumn}>
          <ContactSidebar contact={contact} />
          <ContactDeals contactId={contact.id} />
          {imboxEnabled ? (
            <ImboxRecentConversations contactId={contact.id} title="Диалоги" />
          ) : null}
        </div>
      </div>

      <ContactFormModal open={editOpen} contact={contact} onClose={() => setEditOpen(false)} />

      <ConfirmDialog
        open={archiveOpen}
        title="Убрать контакт в архив?"
        message={`Контакт «${contact.fullName}» будет скрыт из активного списка.`}
        confirmLabel="В архив"
        loading={patch.isPending}
        onConfirm={() => changeStatus('archived')}
        onClose={() => setArchiveOpen(false)}
      />

      <ConfirmDialog
        open={deleteOpen}
        title="Удалить контакт?"
        message={`Контакт «${contact.fullName}» будет удалён из справочника.`}
        confirmLabel="Удалить"
        danger
        loading={remove.isPending}
        onConfirm={removeContact}
        onClose={() => setDeleteOpen(false)}
      />
    </div>
  );
}
