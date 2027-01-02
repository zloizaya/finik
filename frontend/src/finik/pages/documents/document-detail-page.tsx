'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useState } from 'react';
import { DOCUMENT_KIND_LABELS } from '../../entities/document';
import { ContentCard, ErrorState, SectionLoader } from '../../shared/ui';
import { notifyError, notifySuccess } from '../../shared/lib/toasts';
import { currentDocumentId, navigate } from '../../app/router';
import { useAttachmentsQuery } from '../../features/attachments/api/attachments-api';
import { useMeQuery } from '../../features/auth/api/auth-api';
import {
  useArchiveDocumentMutation,
  useDeleteDocumentMutation,
  useDocumentCompletenessQuery,
  useDocumentQuery,
  useUnarchiveDocumentMutation,
} from '../../features/documents/api/documents-api';
import { useDownloadPdfMutation } from '../../features/pdf/api/pdf-api';
import {
  DocumentAttachmentsCard,
  DocumentDetailHeader,
  DocumentEditDialog,
  DocumentHistory,
  DocumentMetadata,
} from '../../features/documents/ui';
import styles from '../../features/documents/ui/document-detail.module.css';

function canManageAttachments(roles: string[] | undefined): boolean {
  return (roles ?? []).some((role) => role === 'admin' || role === 'manager');
}

export function DocumentDetailPage() {
  const id = currentDocumentId();
  const query = useDocumentQuery(id);
  const completeness = useDocumentCompletenessQuery(id);
  const attachments = useAttachmentsQuery('document', id);
  const me = useMeQuery(true);
  const archive = useArchiveDocumentMutation();
  const unarchive = useUnarchiveDocumentMutation();
  const remove = useDeleteDocumentMutation();
  const downloadPdf = useDownloadPdfMutation();
  const [editOpen, setEditOpen] = useState(false);

  if (id === null) {
    return (
      <ErrorState
        message="Некорректный идентификатор документа"
        onRetry={() => navigate('documents')}
      />
    );
  }
  if (query.isLoading) return <SectionLoader />;
  if (query.isError || !query.data) {
    return (
      <ErrorState
        message={query.error?.message ?? 'Документ не найден'}
        onRetry={() => void query.refetch()}
      />
    );
  }

  const document = query.data;
  const files = attachments.data ?? [];

  return (
    <div className={styles.page}>
      <DocumentDetailHeader
        document={document}
        fileName={files[0]?.fileName ?? null}
        archiving={archive.isPending || unarchive.isPending}
        deleting={remove.isPending}
        onEdit={() => setEditOpen(true)}
        onPdf={() =>
          downloadPdf.mutate({
            kind: 'document',
            id: document.id,
            number: document.number,
            date: document.issuedAt,
            name:
              document.kind === 'invoice'
                ? 'Счет'
                : DOCUMENT_KIND_LABELS[document.kind],
          })
        }
        onArchive={() =>
          archive.mutate(
            { id: document.id, reason: 'Архив' },
            { onSuccess: () => notifySuccess('Документ архивирован') },
          )
        }
        onUnarchive={() =>
          unarchive.mutate(document.id, {
            onSuccess: () => notifySuccess('Документ разархивирован'),
          })
        }
        onDelete={() =>
          remove.mutate(document.id, {
            onSuccess: () => {
              notifySuccess('Документ удалён');
              navigate('documents');
            },
            onError: (error) => notifyError('Не удалось удалить документ', error.message),
          })
        }
      />

      <ContentCard ariaLabel="Реквизиты документа" className={styles.card}>
        <DocumentMetadata document={document} completeness={completeness.data} />
        {document.description ? (
          <p className={styles.description}>{document.description}</p>
        ) : null}
      </ContentCard>

      <ContentCard ariaLabel="Файлы документа" className={styles.card}>
        <DocumentAttachmentsCard
          entityType="document"
          entityId={document.id}
          attachments={files}
          loading={attachments.isLoading}
          error={attachments.error}
          canManage={canManageAttachments(me.data?.roles)}
          onRetry={() => void attachments.refetch()}
        />
      </ContentCard>

      <ContentCard ariaLabel="История документа" className={styles.card}>
        <DocumentHistory documentId={document.id} />
      </ContentCard>

      <DocumentEditDialog
        open={editOpen}
        document={document}
        onClose={() => setEditOpen(false)}
      />
    </div>
  );
}
