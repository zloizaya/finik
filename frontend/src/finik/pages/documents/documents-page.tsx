'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useEffect, useState } from 'react';
import { Button, Dialog, Label, Table, Text, TextInput } from '@gravity-ui/uikit';
import type { TableColumnConfig } from '@gravity-ui/uikit';
import { Plus } from '@gravity-ui/icons';
import { ContentCard, DataPagination, EmptyState, ErrorState, PageHeader, SectionLoader } from '../../shared/ui';
import { usePageState } from '../../shared/lib/use-pagination';
import { formatDateRu, today } from '../../shared/lib/date';
import { asKopecks, formatKopecks } from '../../shared/lib/money';
import { notifyError, notifySuccess } from '../../shared/lib/toasts';
import { navigateToDocument } from '../../app/router';
import {
  DOCUMENT_KIND_LABELS,
  DOCUMENT_STATUS_LABELS,
  type CreateDocumentPayload,
  type Document,
  type DocumentKind,
  type DocumentStatus,
} from '../../entities/document';
import { useCreateDocumentMutation, useDocumentsQuery } from '../../features/documents/api/documents-api';

const KIND_OPTIONS: Array<DocumentKind | ''> = ['', 'upd', 'torg12', 'ttn', 'act', 'invoice', 'contract', 'other'];
const STATUS_OPTIONS: Array<DocumentStatus | ''> = ['', 'draft', 'ready', 'signed', 'archived'];

export function DocumentsPage() {
  const [kind, setKind] = useState<DocumentKind | ''>('');
  const [status, setStatus] = useState<DocumentStatus | ''>('');
  const [search, setSearch] = useState('');
  const [createOpen, setCreateOpen] = useState(false);
  const paging = usePageState(25);
  const query = useDocumentsQuery({ kind, status, q: search, ...paging.params });

  useEffect(() => {
    paging.reset();
  }, [kind, status, search, paging.reset]);

  const columns: TableColumnConfig<Document>[] = [
    { id: 'number', name: 'Номер', template: (item) => <strong>{item.number}</strong> },
    { id: 'kind', name: 'Вид', template: (item) => item.kindLabel },
    {
      id: 'status',
      name: 'Статус',
      template: (item) => (
        <Label theme={item.status === 'archived' ? 'normal' : item.status === 'signed' ? 'success' : 'info'} size="xs">
          {item.statusLabel}
        </Label>
      ),
    },
    { id: 'issuedAt', name: 'Дата', template: (item) => formatDateRu(item.issuedAt) },
    { id: 'counterparty', name: 'Контрагент', template: (item) => item.counterpartyName ?? <Text color="secondary">—</Text> },
    {
      id: 'amount',
      name: 'Сумма',
      align: 'end',
      template: (item) =>
        item.amount === null ? <Text color="secondary">—</Text> : <span>{formatKopecks(asKopecks(item.amount))}</span>,
    },
    { id: 'title', name: 'Заголовок', template: (item) => item.title ?? <Text color="secondary">—</Text> },
  ];

  let content: React.ReactNode;
  if (query.isLoading) content = <SectionLoader />;
  else if (query.isError) content = <ErrorState message={query.error.message} onRetry={() => void query.refetch()} />;
  else if (!query.data || query.data.items.length === 0) {
    content = <EmptyState title="Документов пока нет" description="Создайте первый документ или загрузите вложение" />;
  } else {
    content = (
      <>
        <Table
          columns={columns}
          data={query.data.items}
          getRowId={(item) => String(item.id)}
          onRowClick={(item) => navigateToDocument(item.id)}
          width="max"
          qa="documents-table"
        />
        <DataPagination page={query.data} onPageChange={paging.onPageChange} />
      </>
    );
  }

  return (
    <div>
      <PageHeader
        title="Документы"
        subtitle="УПД, ТОРГ-12, ТТН, акты и прочие документы"
        actions={
          <>
            <Button view="action" onClick={() => setCreateOpen(true)} qa="document-create">
              <Plus width={16} height={16} aria-hidden /> Новый документ
            </Button>
            <TextInput label="Поиск" value={search} onUpdate={setSearch} hasClear qa="document-search" />
          </>
        }
      />
      <ContentCard ariaLabel="Реестр документов">
        <div style={{ display: 'flex', gap: 16, marginBottom: 16 }}>
          <label>
            Вид{' '}
            <select value={kind} onChange={(event) => setKind(event.target.value as DocumentKind | '')}>
              {KIND_OPTIONS.map((value) => <option key={value} value={value}>{value === '' ? 'Все' : DOCUMENT_KIND_LABELS[value]}</option>)}
            </select>
          </label>
          <label>
            Статус{' '}
            <select value={status} onChange={(event) => setStatus(event.target.value as DocumentStatus | '')}>
              {STATUS_OPTIONS.map((value) => <option key={value} value={value}>{value === '' ? 'Все' : DOCUMENT_STATUS_LABELS[value]}</option>)}
            </select>
          </label>
        </div>
        {content}
      </ContentCard>
      <CreateDocumentDialog open={createOpen} onClose={() => setCreateOpen(false)} />
    </div>
  );
}

function CreateDocumentDialog({ open, onClose }: { open: boolean; onClose: () => void }) {
  const create = useCreateDocumentMutation();
  const [kind, setKind] = useState<DocumentKind>('upd');
  const [number, setNumber] = useState('');
  const [issuedAt, setIssuedAt] = useState(today());
  const [title, setTitle] = useState('');
  const [amount, setAmount] = useState('');

  const submit = async () => {
    const payload: CreateDocumentPayload = {
      kind,
      issued_at: issuedAt,
      title: title.trim() || null,
      amount: amount === '' ? null : Number(amount),
      currency: 'RUB',
    };
    if (number.trim() !== '') payload.number = number.trim();
    try {
      const document = await create.mutateAsync(payload);
      notifySuccess('Документ создан', document.number);
      onClose();
      navigateToDocument(document.id);
    } catch (error) {
      notifyError('Не удалось создать документ', error instanceof Error ? error.message : undefined);
    }
  };

  return (
    <Dialog open={open} onClose={onClose} size="m" aria-label="Новый документ">
      <Dialog.Header caption="Новый документ" />
      <Dialog.Body>
        <div style={{ display: 'grid', gap: 12 }}>
          <label>
            Вид{' '}
            <select value={kind} onChange={(event) => setKind(event.target.value as DocumentKind)}>
              {(Object.keys(DOCUMENT_KIND_LABELS) as DocumentKind[]).map((value) => (
                <option key={value} value={value}>{DOCUMENT_KIND_LABELS[value]}</option>
              ))}
            </select>
          </label>
          <TextInput label="Номер (пусто — автоматически)" value={number} onUpdate={setNumber} qa="document-number" />
          <TextInput label="Дата" value={issuedAt} onUpdate={setIssuedAt} qa="document-issued-at" />
          <TextInput label="Заголовок" value={title} onUpdate={setTitle} qa="document-title" />
          <TextInput label="Сумма, копейки" value={amount} onUpdate={setAmount} qa="document-amount" />
        </div>
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonCancel={onClose}
        onClickButtonApply={() => void submit()}
        propsButtonApply={{ loading: create.isPending, qa: 'document-submit' }}
        textButtonApply="Создать"
        textButtonCancel="Отмена"
      />
    </Dialog>
  );
}
