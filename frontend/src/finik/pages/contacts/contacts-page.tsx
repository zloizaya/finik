'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useEffect, useState, type ReactNode } from 'react';
import { Button } from '@gravity-ui/uikit';
import { Plus } from '@gravity-ui/icons';
import { ConfirmDialog, ContentCard, DataPagination, ErrorState, PageHeader, SectionLoader } from '../../shared/ui';
import { usePageState } from '../../shared/lib/use-pagination';
import { notifyError, notifySuccess } from '../../shared/lib/toasts';
import { navigateToContact } from '../../app/router';
import type { Contact, ContactStatus } from '../../entities/contact';
import {
  useContactsQuery,
  useDeleteContactMutation,
  usePatchContactMutation,
} from '../../features/contacts/api/contacts-api';
import { ContactFormModal, ContactsEmpty, ContactsTable, ContactsToolbar, useVisibleColumns } from '../../features/contacts/ui';
import styles from '../../features/contacts/ui/contacts.module.css';

export function ContactsPage() {
  const [search, setSearch] = useState('');
  const [status, setStatus] = useState<ContactStatus | null>(null);
  const [createOpen, setCreateOpen] = useState(false);
  const [editing, setEditing] = useState<Contact | null>(null);
  const [archiving, setArchiving] = useState<Contact | null>(null);
  const [deleting, setDeleting] = useState<Contact | null>(null);
  const paging = usePageState(25);
  const resetPaging = paging.reset;
  const { visibleColumns, toggleColumn, resetColumns } = useVisibleColumns();

  useEffect(() => {
    resetPaging();
  }, [search, status, resetPaging]);

  const query = useContactsQuery({ search, status, ...paging.params });
  const patchContact = usePatchContactMutation();
  const deleteContact = useDeleteContactMutation();

  const hasFilters = search.trim() !== '' || status !== null;

  const changeStatus = (contact: Contact, next: ContactStatus) => {
    patchContact.mutate(
      { id: contact.id, payload: { status: next } },
      {
        onSuccess: () => {
          notifySuccess(next === 'archived' ? 'Контакт в архиве' : 'Контакт возвращён из архива');
          setArchiving(null);
        },
        onError: (error) => notifyError('Не удалось изменить статус контакта', error.message),
      },
    );
  };

  const handleDelete = () => {
    if (!deleting) return;
    deleteContact.mutate(deleting.id, {
      onSuccess: () => {
        notifySuccess('Контакт удалён');
        setDeleting(null);
      },
      onError: (error) => notifyError('Не удалось удалить контакт', error.message),
    });
  };

  let content: ReactNode;
  if (query.isLoading) {
    content = <SectionLoader />;
  } else if (query.isError) {
    content = <ErrorState message={query.error.message} onRetry={() => void query.refetch()} />;
  } else if ((query.data?.items ?? []).length === 0) {
    content = <ContactsEmpty filtered={hasFilters} onCreate={() => setCreateOpen(true)} />;
  } else {
    content = (
      <>
        <ContactsTable
          contacts={query.data?.items ?? []}
          visibleColumns={visibleColumns}
          onOpen={(contact) => navigateToContact(contact.id)}
          onEdit={(contact) => setEditing(contact)}
          onDelete={(contact) => setDeleting(contact)}
          onArchive={(contact) => setArchiving(contact)}
          onActivate={(contact) => changeStatus(contact, 'active')}
        />
        <div className={styles.tableFooter}>
          <DataPagination page={query.data} onPageChange={paging.onPageChange} />
        </div>
      </>
    );
  }

  return (
    <div className={styles.page}>
      <PageHeader
        title="Контакты"
        subtitle="Люди, с которыми работает компания: клиенты, поставщики и самостоятельные контакты"
        actions={
          <Button view="action" onClick={() => setCreateOpen(true)} qa="contact-create">
            <Button.Icon>
              <Plus width={16} height={16} aria-hidden />
            </Button.Icon>
            Новый контакт
          </Button>
        }
      />

      <ContactsToolbar
        search={search}
        status={status}
        onSearchChange={setSearch}
        onStatusChange={setStatus}
        visibleColumns={visibleColumns}
        onToggleColumn={toggleColumn}
        onResetColumns={resetColumns}
      />

      <ContentCard className={styles.tableCard} ariaLabel="Список контактов">
        {content}
      </ContentCard>

      <ContactFormModal open={createOpen} onClose={() => setCreateOpen(false)} />
      <ContactFormModal open={editing !== null} contact={editing} onClose={() => setEditing(null)} />

      <ConfirmDialog
        open={archiving !== null}
        title="Убрать контакт в архив?"
        message={`Контакт «${archiving?.fullName ?? ''}» будет скрыт из активного списка.`}
        confirmLabel="В архив"
        loading={patchContact.isPending}
        onConfirm={() => archiving && changeStatus(archiving, 'archived')}
        onClose={() => setArchiving(null)}
      />

      <ConfirmDialog
        open={deleting !== null}
        title="Удалить контакт?"
        message={`Контакт «${deleting?.fullName ?? ''}» будет удалён из справочника.`}
        confirmLabel="Удалить"
        danger
        loading={deleteContact.isPending}
        onConfirm={handleDelete}
        onClose={() => setDeleting(null)}
      />
    </div>
  );
}
