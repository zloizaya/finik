'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useEffect, useState, type ReactNode } from 'react';
import { Button, PlaceholderContainer } from '@gravity-ui/uikit';
import { Plus, TriangleExclamation } from '@gravity-ui/icons';
import { ApiError } from '../../shared/api/http-client';
import { ContentCard, DataPagination, PageHeader, SectionLoader } from '../../shared/ui';
import { usePageState } from '../../shared/lib/use-pagination';
import type { DocumentKind, DocumentStatus } from '../../entities/document';
import { useDocumentsQuery } from '../../features/documents/api/documents-api';
import {
  CreateDocumentDialog,
  DocumentsCards,
  DocumentsEmpty,
  DocumentsTable,
  DocumentsToolbar,
} from '../../features/documents/ui';
import styles from './documents-page.module.css';

export function DocumentsPage() {
  const [kind, setKind] = useState<DocumentKind | ''>('');
  const [status, setStatus] = useState<DocumentStatus | ''>('');
  const [search, setSearch] = useState('');
  const [createOpen, setCreateOpen] = useState(false);
  const paging = usePageState(25);
  const resetPaging = paging.reset;
  const query = useDocumentsQuery({ kind, status, q: search, ...paging.params });

  useEffect(() => {
    resetPaging();
  }, [kind, status, search, resetPaging]);

  const resetFilters = () => {
    setKind('');
    setStatus('');
    setSearch('');
    paging.reset();
  };

  const hasFilters = kind !== '' || status !== '' || search.trim() !== '';

  let content: ReactNode;
  if (query.isLoading) {
    content = <SectionLoader />;
  } else if (query.isError) {
    content = (
      <DocumentsError
        error={query.error}
        onRetry={() => void query.refetch()}
        onReset={resetFilters}
      />
    );
  } else if (!query.data || query.data.items.length === 0) {
    content = (
      <DocumentsEmpty
        filtered={hasFilters}
        onCreate={() => setCreateOpen(true)}
        onReset={resetFilters}
      />
    );
  } else {
    content = (
      <>
        <div className={styles.tableView}>
          <DocumentsTable documents={query.data.items} />
        </div>
        <div className={styles.cardsView}>
          <DocumentsCards documents={query.data.items} />
        </div>
        <div className={styles.tableFooter}>
          <DataPagination page={query.data} onPageChange={paging.onPageChange} />
        </div>
      </>
    );
  }

  return (
    <div className={styles.page}>
      <PageHeader
        title="Документы"
        subtitle="УПД, ТОРГ-12, ТТН, акты и прочие документы"
        actions={
          <Button view="action" onClick={() => setCreateOpen(true)} qa="document-create">
            <Plus width={16} height={16} aria-hidden /> Новый документ
          </Button>
        }
      />

      <DocumentsToolbar
        kind={kind}
        status={status}
        search={search}
        onKindChange={setKind}
        onStatusChange={setStatus}
        onSearchChange={setSearch}
      />

      <ContentCard ariaLabel="Реестр документов" className={styles.tableCard}>
        {content}
      </ContentCard>

      <CreateDocumentDialog open={createOpen} onClose={() => setCreateOpen(false)} />
    </div>
  );
}

/** Ошибка загрузки реестра с подсказкой и сбросом фильтров. */
function DocumentsError({
  error,
  onRetry,
  onReset,
}: {
  error: Error;
  onRetry: () => void;
  onReset: () => void;
}) {
  const details =
    error instanceof ApiError && error.isValidationError
      ? Object.entries(error.errorData)
          .flatMap(([field, messages]) => messages.map((message) => `${field}: ${message}`))
          .join('; ')
      : '';

  return (
    <PlaceholderContainer
      image={<TriangleExclamation width={40} height={40} aria-hidden />}
      title="Не удалось загрузить документы"
      description={
        details
          ? `Сервер отклонил параметры запроса (${details}). Проверьте фильтры или сбросьте их.`
          : `${error.message} Проверьте фильтры или повторите попытку.`
      }
      actions={[
        { text: 'Повторить', view: 'outlined', onClick: onRetry },
        { text: 'Сбросить фильтры', view: 'outlined', onClick: onReset },
      ]}
      size="m"
      maxWidth={480}
      align="center"
      qa="error-state"
    />
  );
}
