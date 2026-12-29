'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useState } from 'react';
import { Button, Label, Tooltip } from '@gravity-ui/uikit';
import { ArrowUpFromLine, FileText } from '@gravity-ui/icons';
import {
  DOCUMENT_KIND_LABELS,
  DOCUMENT_STATUS_LABELS,
  type Document,
} from '../../../entities/document';
import { dealDocumentTemplateId } from '../../../entities/deal';
import { errorToMessage } from '../../../shared/lib/form';
import { formatDateRu } from '../../../shared/lib/date';
import { triggerBlobDownload } from '../../../shared/lib/download';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { MEDIA_MOBILE, useMediaQuery } from '../../../shared/lib/use-media-query';
import { ErrorState } from '../../../shared/ui';
import { TableSkeleton } from '../../../shared/ui/data-table';
import { useDownloadDealDocxMutation } from '../api/deals-api';
import { useDownloadPdfMutation } from '../../pdf/api/pdf-api';
import { DealEmptyState } from './deal-empty-state';
import styles from './deal-detail.module.css';

export type DealFeedDocument = Document & { type?: 'document' };

interface DealDocumentsTabProps {
  dealId: number;
  documents: DealFeedDocument[];
  feedLoading: boolean;
  feedError: unknown;
  onRetry: () => void;
  canManage: boolean;
  uploading: boolean;
  uploadError: string | null;
  onGenerate: () => void;
  onUploadClick: () => void;
}

function documentStatusTheme(
  status: Document['status'],
): 'normal' | 'info' | 'success' | 'warning' {
  if (status === 'signed') return 'success';
  if (status === 'ready') return 'info';
  if (status === 'archived') return 'warning';
  return 'normal';
}

export function DealDocumentsTab({
  dealId,
  documents,
  feedLoading,
  feedError,
  onRetry,
  canManage,
  uploading,
  uploadError,
  onGenerate,
  onUploadClick,
}: DealDocumentsTabProps) {
  const isMobile = useMediaQuery(MEDIA_MOBILE);
  const pdfMutation = useDownloadPdfMutation();
  const docxMutation = useDownloadDealDocxMutation();
  const [actionError, setActionError] = useState<string | null>(null);

  const handleDocx = async (document: DealFeedDocument) => {
    setActionError(null);
    try {
      const result = await docxMutation.mutateAsync({
        dealId,
        documentId: document.id,
      });
      triggerBlobDownload(result.blob, result.filename);
      notifySuccess('DOCX скачан', result.filename);
    } catch (error) {
      const message = errorToMessage(error);
      setActionError(message);
      notifyError('Не удалось скачать DOCX', message);
    }
  };

  const readOnlyReason = !canManage ? 'Только просмотр: недостаточно прав' : null;

  const toolbar = (
    <div className={styles.tabToolbar}>
      <div className={styles.tabToolbarActions}>
        <Tooltip content={readOnlyReason ?? ''} disabled={readOnlyReason === null} disablePortal>
          <span className={styles.disabledWrap} tabIndex={readOnlyReason ? 0 : undefined}>
            <Button
              view="outlined"
              onClick={onGenerate}
              disabled={!canManage}
              qa="deal-document-generate"
            >
              <FileText width={16} height={16} aria-hidden />
              Сгенерировать документ
            </Button>
          </span>
        </Tooltip>
        <Tooltip content={readOnlyReason ?? ''} disabled={readOnlyReason === null} disablePortal>
          <span className={styles.disabledWrap} tabIndex={readOnlyReason ? 0 : undefined}>
            <Button
              view="outlined"
              onClick={onUploadClick}
              loading={uploading}
              disabled={!canManage || uploading}
              qa="deal-document-upload"
            >
              <ArrowUpFromLine width={16} height={16} aria-hidden />
              Загрузить документ
            </Button>
          </span>
        </Tooltip>
      </div>
    </div>
  );

  if (feedLoading && documents.length === 0) {
    return (
      <div className={styles.tabContent} data-qa="deal-documents-tab">
        {toolbar}
        <TableSkeleton rows={4} columns={5} label="Загрузка документов сделки" />
      </div>
    );
  }

  if (feedError && documents.length === 0) {
    return (
      <div className={styles.tabContent} data-qa="deal-documents-tab">
        {toolbar}
        <ErrorState
          message={`Не удалось загрузить документы сделки: ${errorToMessage(feedError)}`}
          onRetry={onRetry}
        />
      </div>
    );
  }

  const actions = (document: DealFeedDocument) => (
    <div className={styles.inlineActions}>
      <Button
        view="flat"
        size="s"
        href={`#/documents/${document.id}`}
        qa={`deal-document-open-item-${document.id}`}
      >
        Открыть
      </Button>
      <Button
        view="flat"
        size="s"
        onClick={() =>
          pdfMutation.mutate({ kind: 'document', id: document.id, number: document.number })
        }
        qa={`deal-document-pdf-${document.id}`}
      >
        PDF
      </Button>
      {dealDocumentTemplateId(document.extra) !== null ? (
        <Button
          view="flat"
          size="s"
          onClick={() => void handleDocx(document)}
          qa={`deal-document-docx-${document.id}`}
        >
          DOCX
        </Button>
      ) : null}
    </div>
  );

  return (
    <div className={styles.tabContent} data-qa="deal-documents-tab">
      {toolbar}
      {uploadError ? (
        <div className={styles.inlineAlert} role="alert" data-qa="deal-documents-upload-error">
          {uploadError}
        </div>
      ) : null}
      {actionError ? (
        <div className={styles.inlineAlert} role="alert" data-qa="deal-documents-action-error">
          {actionError}
        </div>
      ) : null}

      {documents.length === 0 ? (
        <DealEmptyState
          icon={FileText}
          title="Документов пока нет"
          description="Сгенерируйте документ по DOCX-шаблону или загрузите готовый файл."
          action={
            canManage ? (
              <>
                <Button view="outlined" onClick={onGenerate} qa="deal-document-generate-empty">
                  Сгенерировать документ
                </Button>
                <Button
                  view="outlined"
                  loading={uploading}
                  onClick={onUploadClick}
                  qa="deal-document-upload-empty"
                >
                  Загрузить документ
                </Button>
              </>
            ) : undefined
          }
          qa="deal-documents-empty"
        />
      ) : isMobile ? (
        <ul className={styles.mobileCards} aria-label="Документы сделки" data-qa="deal-documents-cards">
          {documents.map((document) => (
            <li key={document.id} className={styles.mobileCard} data-qa={`deal-document-card-${document.id}`}>
              <div className={styles.mobileCardHead}>
                <span className={styles.mobileCardTitle}>
                  {documentsTitle(document)}
                </span>
                <Label size="xs" theme={documentStatusTheme(document.status)}>
                  {DOCUMENT_STATUS_LABELS[document.status] ?? document.statusLabel ?? document.status}
                </Label>
              </div>
              <div className={styles.mobileCardRows}>
                <div>
                  <span className={styles.cardFieldLabel}>Тип</span>
                  <span>{DOCUMENT_KIND_LABELS[document.kind] ?? document.kindLabel ?? document.kind}</span>
                </div>
                <div>
                  <span className={styles.cardFieldLabel}>Номер</span>
                  <span>{document.number || 'Без номера'}</span>
                </div>
                <div>
                  <span className={styles.cardFieldLabel}>Дата</span>
                  <span>{document.issuedAt ? formatDateRu(document.issuedAt) : '—'}</span>
                </div>
              </div>
              {actions(document)}
            </li>
          ))}
        </ul>
      ) : (
        <div className={styles.tableScroll}>
          <table className={styles.dataTable} data-qa="deal-documents-table">
            <caption className={styles.srOnly}>Документы сделки</caption>
            <thead>
              <tr>
                <th scope="col">Тип</th>
                <th scope="col">Номер</th>
                <th scope="col">Дата</th>
                <th scope="col">Статус</th>
                <th scope="col" className={styles.colActions}>
                  <span className={styles.srOnly}>Действия</span>
                </th>
              </tr>
            </thead>
            <tbody>
              {documents.map((document) => (
                <tr key={document.id} data-qa={`deal-document-row-${document.id}`}>
                  <td>
                    <div className={styles.strongCell}>
                      {DOCUMENT_KIND_LABELS[document.kind] ?? document.kindLabel ?? document.kind}
                    </div>
                    {document.title ? (
                      <div className={styles.secondaryText}>{document.title}</div>
                    ) : null}
                  </td>
                  <td className={styles.nowrapCell}>
                    {document.number || <span className={styles.secondaryText}>Без номера</span>}
                  </td>
                  <td className={styles.nowrapCell}>
                    {document.issuedAt ? formatDateRu(document.issuedAt) : '—'}
                  </td>
                  <td>
                    <Label size="xs" theme={documentStatusTheme(document.status)}>
                      {DOCUMENT_STATUS_LABELS[document.status] ?? document.statusLabel ?? document.status}
                    </Label>
                  </td>
                  <td className={styles.colActions}>{actions(document)}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
    </div>
  );
}

function documentsTitle(document: DealFeedDocument): string {
  const kind = DOCUMENT_KIND_LABELS[document.kind] ?? document.kindLabel ?? document.kind;
  const number = document.number ? `№${document.number}` : '';
  const title = document.title?.trim();
  return [kind, number, title].filter(Boolean).join(' · ');
}
