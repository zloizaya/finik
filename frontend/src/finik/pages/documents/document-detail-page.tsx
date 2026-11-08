'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { Button, Label, Text } from '@gravity-ui/uikit';
import { ArrowLeft } from '@gravity-ui/icons';
import { ContentCard, ErrorState, PageHeader, SectionLoader } from '../../shared/ui';
import { formatDateRu } from '../../shared/lib/date';
import { asKopecks, formatKopecks } from '../../shared/lib/money';
import { notifyError, notifySuccess } from '../../shared/lib/toasts';
import { currentDocumentId, navigate } from '../../app/router';
import { RoleAwareAttachmentsPanel } from '../../features/attachments/ui/attachments-panel';
import { AuditHistoryTab } from '../../features/audit/ui/audit-history-tab';
import {
  documentPdfUrl,
  useArchiveDocumentMutation,
  useDeleteDocumentMutation,
  useDocumentCompletenessQuery,
  useDocumentQuery,
  useUnarchiveDocumentMutation,
} from '../../features/documents/api/documents-api';

function Field({ label, value }: { label: string; value: React.ReactNode }) {
  return (
    <div style={{ display: 'grid', gap: 2 }}>
      <Text color="secondary" variant="caption-1">{label}</Text>
      <Text>{value}</Text>
    </div>
  );
}

export function DocumentDetailPage() {
  const id = currentDocumentId();
  const query = useDocumentQuery(id);
  const completeness = useDocumentCompletenessQuery(id);
  const archive = useArchiveDocumentMutation();
  const unarchive = useUnarchiveDocumentMutation();
  const remove = useDeleteDocumentMutation();

  if (id === null) {
    return <ErrorState message="Некорректный идентификатор документа" onRetry={() => navigate('documents')} />;
  }
  if (query.isLoading) return <SectionLoader />;
  if (query.isError || !query.data) {
    return <ErrorState message={query.error?.message ?? 'Документ не найден'} onRetry={() => void query.refetch()} />;
  }
  const document = query.data;

  return (
    <div>
      <PageHeader
        title={`${document.kindLabel} ${document.number}`}
        subtitle={document.title ?? 'Документ'}
        actions={
          <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap' }}>
            <Button view="outlined" onClick={() => window.open(documentPdfUrl(document.id), '_blank', 'noopener')} qa="document-pdf">
              PDF
            </Button>
            {document.status === 'archived' ? (
              <Button view="outlined" onClick={() => unarchive.mutate(document.id, { onSuccess: () => notifySuccess('Документ разархивирован') })}>
                Разархивировать
              </Button>
            ) : (
              <Button view="outlined" onClick={() => archive.mutate({ id: document.id, reason: 'Архив' }, { onSuccess: () => notifySuccess('Документ архивирован') })}>
                В архив
              </Button>
            )}
            <Button
              view="outlined"
              onClick={() => remove.mutate(document.id, {
                onSuccess: () => { notifySuccess('Документ удалён'); navigate('documents'); },
                onError: (error) => notifyError('Не удалось удалить документ', error.message),
              })}
            >
              Удалить
            </Button>
            <Button view="flat" onClick={() => navigate('documents')}>
              <ArrowLeft width={16} height={16} aria-hidden /> К списку
            </Button>
          </div>
        }
      />
      <ContentCard ariaLabel="Реквизиты документа">
        <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fill, minmax(220px, 1fr))', gap: 16 }}>
          <Field label="Вид" value={document.kindLabel} />
          <Field label="Статус" value={<Label size="xs" theme={document.status === 'archived' ? 'normal' : 'info'}>{document.statusLabel}</Label>} />
          <Field label="Дата" value={formatDateRu(document.issuedAt)} />
          <Field label="Контрагент" value={document.counterpartyName ?? '—'} />
          <Field label="Сумма" value={document.amount === null ? '—' : formatKopecks(asKopecks(document.amount))} />
          <Field label="Валюта" value={document.currency} />
          <Field label="Источник" value={document.sourceEntityType ? `${document.sourceEntityType} #${document.sourceEntityId}` : '—'} />
          <Field label="Комплектность" value={completeness.data ? (completeness.data.complete ? 'Полный' : `Нет: ${completeness.data.missing.join(', ')}`) : '—'} />
        </div>
        {document.description ? <p>{document.description}</p> : null}
      </ContentCard>
      <ContentCard ariaLabel="Вложения документа">
        <RoleAwareAttachmentsPanel entityType="document" entityId={document.id} />
      </ContentCard>
      <ContentCard ariaLabel="История документа">
        <AuditHistoryTab entityType="document" entityId={String(document.id)} />
      </ContentCard>
    </div>
  );
}
