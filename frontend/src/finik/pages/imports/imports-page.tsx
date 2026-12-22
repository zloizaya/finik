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

import { useState } from 'react';
import { Button, DropdownMenu, Label, Table, Text } from '@gravity-ui/uikit';
import type { DropdownMenuItem } from '@gravity-ui/uikit';
import type { TableColumnConfig as TableColumn } from '@gravity-ui/uikit';
import { ArrowDownFromLine, ListUl } from '@gravity-ui/icons';
import { Dialog } from '@/finik/shared/ui/app-dialog';
import { formatDateTimeRu } from '../../shared/lib/date';
import { usePageState } from '../../shared/lib/use-pagination';
import {
  ContentCard,
  DataPagination,
  EmptyState,
  ErrorState,
  PageHeader,
  SectionLoader,
} from '../../shared/ui';
import type { ImportSession } from '../../entities/import';
import { useImportSessionsQuery } from '../../features/import/api/import-api';
import dynamic from 'next/dynamic';
import styles from './imports-page.module.css';

const ImportWizardModal = dynamic(
  () => import('../../features/import/ui/import-wizard-modal').then((module) => module.ImportWizardModal),
  { ssr: false },
);

function StatusLabel({ session }: { session: ImportSession }) {
  if (session.status === 'committed') {
    return <Label theme="success" size="s">{session.statusLabel}</Label>;
  }
  return <Label theme="info" size="s">{session.statusLabel}</Label>;
}

function RowActions({
  session,
  onShowErrors,
}: {
  session: ImportSession;
  onShowErrors: (session: ImportSession) => void;
}) {
  const items: DropdownMenuItem[] = [];
  if (session.errors.length > 0) {
    items.push({
      action: () => onShowErrors(session),
      text: 'Ошибки строк',
      iconStart: <ListUl width={16} height={16} />,
    });
  }
  if (items.length === 0) return null;
  return <DropdownMenu items={items} switcher={<Button>…</Button>} />;
}

/** Журнал импорта: GET /imports + мастер загрузки CSV/XLSX. */
export function ImportsPage() {
  const [wizardOpen, setWizardOpen] = useState(false);
  const [errorsSession, setErrorsSession] = useState<ImportSession | null>(null);
  const paging = usePageState(25);

  const sessionsQuery = useImportSessionsQuery(paging.params);

  const columns: TableColumn<ImportSession>[] = [
    { id: 'id', name: 'ID', template: (session) => session.id },
    {
      id: 'fileName',
      name: 'Файл',
      template: (session) => <span className={styles.fileName}>{session.fileName}</span>,
    },
    { id: 'status', name: 'Статус', template: (session) => <StatusLabel session={session} /> },
    {
      id: 'counts',
      name: 'Импортировано / пропущено',
      template: (session) => `${session.importedCount} / ${session.skippedCount}`,
    },
    {
      id: 'size',
      name: 'Размер',
      template: (session) => `${Math.ceil(session.size / 1024)} КБ`,
    },
    {
      id: 'createdAt',
      name: 'Загружено',
      template: (session) => (
        <span className={styles.date}>{formatDateTimeRu(session.createdAt)}</span>
      ),
    },
    {
      id: 'committedAt',
      name: 'Применено',
      template: (session) =>
        session.committedAt ? (
          <span className={styles.date}>{formatDateTimeRu(session.committedAt)}</span>
        ) : (
          <Text color="secondary">—</Text>
        ),
    },
    { id: 'createdBy', name: 'Кем', template: (session) => session.createdBy },
    {
      id: 'actions',
      name: '',
      template: (session) => (
        <RowActions session={session} onShowErrors={setErrorsSession} />
      ),
    },
  ];

  let content: React.ReactNode;
  if (sessionsQuery.isLoading) {
    content = <SectionLoader />;
  } else if (sessionsQuery.isError) {
    content = (
      <ErrorState
        message={sessionsQuery.error.message}
        onRetry={() => void sessionsQuery.refetch()}
      />
    );
  } else if (!sessionsQuery.data || sessionsQuery.data.items.length === 0) {
    content = (
      <EmptyState
        title="Импортов пока нет"
        description="Загрузите CSV или XLSX с операциями — файл пройдёт предпросмотр перед записью"
        action={
          <Button view="action" onClick={() => setWizardOpen(true)}>
            Загрузить файл
          </Button>
        }
      />
    );
  } else {
    content = (
      <>
        <Table
          columns={columns}
          data={sessionsQuery.data.items}
          getRowId={(session) => String(session.id)}
          width="max"
          qa="imports-table"
        />
        <DataPagination page={sessionsQuery.data} onPageChange={paging.onPageChange} />
      </>
    );
  }

  return (
    <div className={styles.page}>
      <PageHeader
        title="Импорт операций"
        subtitle="Загрузка доходов и расходов из CSV/XLSX с предпросмотром и сопоставлением колонок"
      />
      <div className={styles.toolbar}>
        <Button view="action" onClick={() => setWizardOpen(true)} qa="import-open-wizard">
          <ArrowDownFromLine width={16} height={16} />
          Загрузить файл
        </Button>
      </div>
      <ContentCard ariaLabel="Журнал импорта" className={styles.tableCard}>
        {content}
      </ContentCard>

      {wizardOpen ? (
        <ImportWizardModal open={true} onClose={() => setWizardOpen(false)} />
      ) : null}

      <Dialog
        open={errorsSession !== null}
        onClose={() => setErrorsSession(null)}
        qa="import-errors-modal"
      >
        <Dialog.Header caption={`Ошибки — ${errorsSession?.fileName ?? ''}`} />
        <Dialog.Body>
          <ul className={styles.errorList}>
            {(errorsSession?.errors ?? []).map((error, index) => (
              <li key={index}>{error}</li>
            ))}
          </ul>
        </Dialog.Body>
        <Dialog.Footer
          onClickButtonApply={() => setErrorsSession(null)}
          textButtonApply="Закрыть"
          propsButtonApply={{ view: 'action' }}
        />
      </Dialog>
    </div>
  );
}
