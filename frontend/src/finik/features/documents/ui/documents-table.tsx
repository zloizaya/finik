'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { Table } from '@gravity-ui/uikit';
import type { TableColumnConfig } from '@gravity-ui/uikit';
import type { Document } from '../../../entities/document';
import { formatDateRu } from '../../../shared/lib/date';
import { navigateToDocument } from '../../../app/router';
import { useModuleEnabled } from '../../modules/ui/module-gate';
import {
  Dash,
  DocumentAmount,
  DocumentKindLabel,
  DocumentNumber,
  DocumentStatusLabel,
  DocumentTitle,
} from './document-display';
import styles from './documents.module.css';

const columns: TableColumnConfig<Document>[] = [
  {
    id: 'number',
    name: 'Номер',
    template: (item) => <DocumentNumber number={item.number} />,
  },
  {
    id: 'kind',
    name: 'Вид',
    template: (item) => <DocumentKindLabel label={item.kindLabel} />,
  },
  {
    id: 'status',
    name: 'Статус',
    template: (item) => <DocumentStatusLabel status={item.status} label={item.statusLabel} />,
  },
  {
    id: 'issuedAt',
    name: 'Дата',
    template: (item) => (item.issuedAt === '' ? <Dash /> : formatDateRu(item.issuedAt)),
  },
  {
    id: 'counterparty',
    name: 'Контрагент',
    template: (item) => item.counterpartyName ?? <Dash />,
  },
  {
    id: 'amount',
    name: 'Сумма',
    align: 'end',
    className: styles.hideNarrow,
    template: (item) => <DocumentAmount amount={item.amount} />,
  },
  {
    id: 'title',
    name: 'Документ',
    template: (item) => <DocumentTitle title={item.title} />,
  },
];

/** Таблица реестра документов. */
export function DocumentsTable({ documents }: { documents: Document[] }) {
  const counterpartyEnabled = useModuleEnabled('counterparty');
  const visibleColumns = counterpartyEnabled
    ? columns
    : columns.filter((column) => column.id !== 'counterparty');
  return (
    <div className={styles.tableWrap}>
      <Table
        columns={visibleColumns}
        data={documents}
        getRowId={(item) => String(item.id)}
        onRowClick={(item) => navigateToDocument(item.id)}
        width="max"
        className={styles.table}
        qa="documents-table"
      />
    </div>
  );
}
